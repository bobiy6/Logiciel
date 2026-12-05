<?php

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Loyalty\Models\PointTransaction;
use App\Modules\Loyalty\Services\PointsService;
use App\Modules\Sales\Models\Product;
use App\Modules\Sales\Services\InvoiceService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../Sales/helpers.php';

beforeEach(function () {
    $this->org = provisionOrganization('Alpha');
    inTenant($this->org['organization'], function () {
        app(FeatureManager::class)->set('points', true);
        $this->pack = Product::create(['type' => 'service', 'sku' => 'PACK50', 'name' => 'Pack 50 points', 'price' => 50, 'vat_code' => 'zero', 'points_credit' => 50]);
        $this->service = Product::create(['type' => 'service', 'sku' => 'NETT', 'name' => 'Nettoyage PC', 'price' => 30.25, 'vat_code' => 'standard', 'payable_with_points' => true]);
    });
    $this->customer = salesCustomer($this->org);
});

function pointsLine(Product $p, int $qty = 1): array
{
    return ['product_id' => $p->id, 'description' => $p->name, 'quantity' => $qty, 'unit_price' => (string) $p->price, 'vat_code' => $p->vat_code];
}

function pay(array $org, $invoice, string $amount, string $method = 'points')
{
    return inTenant($org['organization'], fn () => app(InvoiceService::class)->addPayment($invoice, ['amount' => $amount, 'method' => $method], $org['manager']));
}

it('crédite les points à l\'émission d\'une facture de pack et les retire sur note de crédit', function () {
    $invoice = salesInvoice($this->org, [pointsLine($this->pack, 2)], true, $this->customer);
    expect((float) $this->customer->fresh()->points_balance)->toBe(100.0);

    inTenant($this->org['organization'], function () use ($invoice) {
        app(TenantContext::class)->setStore($this->org['store']);
        $t = PointTransaction::first();
        expect($t->type)->toBe('purchase')->and($t->source_id)->toBe($invoice->id);
        app(InvoiceService::class)->cancel($invoice, $this->org['manager'], 'Erreur');
    });
    expect((float) $this->customer->fresh()->points_balance)->toBe(0.0);
});

it('n\'accepte le paiement en points que pour les articles payables en points et dans la limite du solde', function () {
    salesInvoice($this->org, [pointsLine($this->pack)], true, $this->customer); // 50 points
    $invoice = salesInvoice($this->org, [pointsLine($this->service), ['description' => 'Pièce', 'quantity' => 1, 'unit_price' => '100', 'vat_code' => 'standard']], true, $this->customer);

    expect(fn () => pay($this->org, $invoice, '40'))->toThrow(ValidationException::class); // > 30,25 € payables en points
    pay($this->org, $invoice, '30.25');
    expect((float) $this->customer->fresh()->points_balance)->toBe(19.75);

    $other = salesInvoice($this->org, [pointsLine($this->service)], true, $this->customer);
    expect(fn () => pay($this->org, $other, '30.25'))->toThrow(ValidationException::class); // solde insuffisant
    expect((float) $this->customer->fresh()->points_balance)->toBe(19.75);

    $plain = salesInvoice($this->org, customer: $this->customer);
    expect(fn () => pay($this->org, $plain, '5'))->toThrow(ValidationException::class, 'Aucun article');
});

it('rend les points quand le paiement est supprimé', function () {
    salesInvoice($this->org, [pointsLine($this->pack)], true, $this->customer);
    $invoice = salesInvoice($this->org, [pointsLine($this->service)], true, $this->customer);
    $payment = pay($this->org, $invoice, '30.25');
    expect((float) $this->customer->fresh()->points_balance)->toBe(19.75);

    inTenant($this->org['organization'], fn () => app(InvoiceService::class)->deletePayment($payment, $this->org['manager']));
    expect((float) $this->customer->fresh()->points_balance)->toBe(50.0);
});

it('applique la valeur du point configurée', function () {
    $this->actingAs($this->org['manager'])->put(route('points.settings'), ['point_value' => '0.50'])->assertSessionHasNoErrors();
    salesInvoice($this->org, [pointsLine($this->pack)], true, $this->customer); // 50 points = 25 €
    $invoice = salesInvoice($this->org, [pointsLine($this->service)], true, $this->customer);
    pay($this->org, $invoice, '20');
    expect((float) $this->customer->fresh()->points_balance)->toBe(10.0);
});

it('réserve l\'ajustement manuel au manager, avec un motif obligatoire', function () {
    $tech = userWithRole($this->org['organization'], 'sales');
    $this->actingAs($tech)->post(route('customers.points.adjust', $this->customer), ['points' => 10, 'reason' => 'Test'])->assertForbidden();

    $this->actingAs($this->org['manager'])->post(route('customers.points.adjust', $this->customer), ['points' => 10])->assertSessionHasErrors('reason');
    $this->actingAs($this->org['manager'])->post(route('customers.points.adjust', $this->customer), ['points' => 10, 'reason' => 'Geste commercial'])->assertSessionHasNoErrors();
    $this->actingAs($this->org['manager'])->post(route('customers.points.adjust', $this->customer), ['points' => -20, 'reason' => 'Correction'])->assertSessionHasErrors('points');

    expect((float) $this->customer->fresh()->points_balance)->toBe(10.0);
    inTenant($this->org['organization'], fn () => expect(AuditLog::where('action', 'points.adjusted')->count())->toBe(1));
});

it('fait expirer les points les plus anciens en premier', function () {
    Carbon::setTestNow(now()->subMonths(14));
    inTenant($this->org['organization'], fn () => app(PointsService::class)->adjust($this->customer, 30, 'Ancien', $this->org['manager']));
    Carbon::setTestNow(now()->addMonths(13));
    inTenant($this->org['organization'], fn () => app(PointsService::class)->adjust($this->customer, -10, 'Utilisation', $this->org['manager']));
    Carbon::setTestNow(now()->addDays(20));
    inTenant($this->org['organization'], fn () => app(PointsService::class)->adjust($this->customer, 25, 'Récent', $this->org['manager']));
    Carbon::setTestNow();

    inTenant($this->org['organization'], fn () => expect(app(PointsService::class)->expire(12))->toBe(1));
    expect((float) $this->customer->fresh()->points_balance)->toBe(25.0); // 30 - 10 = 20 anciens points expirés
    inTenant($this->org['organization'], fn () => expect(app(PointsService::class)->expire(12))->toBe(0));
});

it('protège le journal des points et vérifie les soldes', function () {
    inTenant($this->org['organization'], fn () => app(PointsService::class)->adjust($this->customer, 5, 'Test', $this->org['manager']));
    expect(fn () => DB::transaction(fn () => DB::table('point_transactions')->update(['points' => 500])))->toThrow(Exception::class);
    expect(fn () => DB::transaction(fn () => DB::table('point_transactions')->delete()))->toThrow(Exception::class);
    expect(Artisan::call('points:verify'))->toBe(0);

    DB::table('customers')->where('id', $this->customer->id)->update(['points_balance' => 999]);
    expect(Artisan::call('points:verify'))->toBe(1);
});

it('prépare la facture d\'un pack depuis la fiche client et affiche la page des points', function () {
    $this->actingAs($this->org['manager'])->post(route('customers.points.pack', $this->customer), ['product_id' => $this->pack->id])->assertRedirect();
    $this->actingAs($this->org['manager'])->get(route('points.index'))->assertOk()->assertInertia(fn ($p) => $p->component('Loyalty/Index')->has('packs', 1));
    $this->actingAs($this->org['manager'])->get(route('customers.show', $this->customer))->assertOk()->assertInertia(fn ($p) => $p->where('points.balance', 0));
});

it('isole les mouvements de points par organisation', function () {
    inTenant($this->org['organization'], fn () => app(PointsService::class)->adjust($this->customer, 5, 'Test', $this->org['manager']));
    $other = provisionOrganization('Beta', 'FR');
    inTenant($other['organization'], fn () => expect(PointTransaction::count())->toBe(0));
    app(FeatureManager::class)->flush();
    inTenant($other['organization'], fn () => app(FeatureManager::class)->set('points', true));
    $this->actingAs($other['manager'])->post(route('customers.points.adjust', $this->customer), ['points' => 1, 'reason' => 'x'])->assertNotFound();
});
