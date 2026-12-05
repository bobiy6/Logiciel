<?php

use App\Modules\Core\Services\FeatureManager;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Pos\Models\CashMovement;
use App\Modules\Pos\Models\PosSale;
use App\Modules\Pos\Models\Register;
use App\Modules\Pos\Models\RegisterSession;
use App\Modules\Pos\Services\PosService;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\Product;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../Sales/helpers.php';
require_once __DIR__.'/../Inventory/helpers.php';

beforeEach(function () {
    Storage::fake('local');
    $this->org = provisionOrganization('Alpha');
    $this->product = stockProduct($this->org, 10, ['price' => '29.90', 'name' => 'Chargeur USB-C']);
    inTenant($this->org['organization'], function () {
        app(TenantContext::class)->setStore($this->org['store']);
        $this->register = Register::create(['store_id' => $this->org['store']->id, 'name' => 'Comptoir']);
        $this->session = app(PosService::class)->open($this->register, '150', $this->org['manager']);
    });
});

function posRun(array $org, Closure $fn): mixed
{
    return inTenant($org['organization'], function () use ($org, $fn) {
        app(TenantContext::class)->setStore($org['store']);

        return $fn(app(PosService::class));
    });
}

function sell(array $org, $session, array $lines, array $payments, array $options = [], $customer = null)
{
    return posRun($org, fn (PosService $pos) => $pos->checkout($session, $lines, $payments, $customer, $org['manager'], $options));
}

it('encaisse une vente : ticket numéroté, figé, chaîné et stock mis à jour', function () {
    $sale = sell($this->org, $this->session, [['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => '29.90'], ['description' => 'Protection écran posée', 'quantity' => 1, 'unit_price' => '15', 'vat_code' => 'standard']],
        [['method' => 'cash', 'amount' => '74.80']], ['cash_given' => '100']);

    expect($sale->number)->toBe('BXL-T'.now()->year.'-000001')
        ->and((string) $sale->total_gross)->toBe('74.80')->and((string) $sale->change_given)->toBe('25.20')
        ->and((string) $sale->total_vat)->toBe('12.98');
    inTenant($this->org['organization'], fn () => expect((float) StockLevel::where('product_id', $this->product->id)->value('quantity'))->toBe(8.0));

    $second = sell($this->org, $this->session, [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => '29.90']], [['method' => 'card', 'amount' => '29.90']]);
    expect($second->previous_hash)->toBe($sale->hash);

    expect(fn () => DB::transaction(fn () => DB::table('pos_sales')->where('id', $sale->id)->update(['total_gross' => 1])))->toThrow(Exception::class);
    expect(fn () => DB::transaction(fn () => DB::table('pos_sales')->where('id', $sale->id)->delete()))->toThrow(Exception::class);
    expect(fn () => DB::transaction(fn () => DB::table('pos_sale_lines')->where('pos_sale_id', $sale->id)->update(['quantity' => 9])))->toThrow(Exception::class);
    expect(Artisan::call('pos:verify'))->toBe(0);
});

it('refuse un paiement incomplet, un moyen indisponible ou des espèces au-delà du plafond légal', function () {
    $line = [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => '29.90']];
    expect(fn () => sell($this->org, $this->session, $line, [['method' => 'cash', 'amount' => '20']]))->toThrow(ValidationException::class);
    expect(fn () => sell($this->org, $this->session, $line, [['method' => 'transfer', 'amount' => '29.90']]))->toThrow(ValidationException::class);
    expect(fn () => sell($this->org, $this->session, $line, [['method' => 'points', 'amount' => '29.90']]))->toThrow(ValidationException::class);
    expect(fn () => sell($this->org, $this->session, [['description' => 'Ordinateur', 'quantity' => 1, 'unit_price' => '3500', 'vat_code' => 'standard']], [['method' => 'cash', 'amount' => '3500']]))->toThrow(ValidationException::class, 'limité');
    expect(fn () => sell($this->org, $this->session, $line, [['method' => 'cash', 'amount' => '29.90']], ['cash_given' => '10']))->toThrow(ValidationException::class);
    inTenant($this->org['organization'], fn () => expect(PosSale::count())->toBe(0));
});

it('accepte plusieurs moyens de paiement et produit une facture au choix du client', function () {
    $customer = salesCustomer($this->org);
    $invoice = sell($this->org, $this->session, [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => '29.90']],
        [['method' => 'cash', 'amount' => '10'], ['method' => 'card', 'amount' => '19.90']], ['document' => 'invoice'], $customer);

    expect($invoice)->toBeInstanceOf(Invoice::class)->and($invoice->status)->toBe('issued')->and($invoice->payment_status)->toBe('paid');
    inTenant($this->org['organization'], function () {
        expect(Payment::where('register_session_id', $this->session->id)->count())->toBe(2)
            ->and((float) StockLevel::where('product_id', $this->product->id)->value('quantity'))->toBe(9.0);
    });
    $report = posRun($this->org, fn (PosService $pos) => $pos->report($this->session->fresh()));
    expect($report['total'])->toBe('29.90')->and($report['expected_cash'])->toBe('160.00');

    expect(fn () => sell($this->org, $this->session, [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => '29.90']], [['method' => 'card', 'amount' => '29.90']], ['document' => 'invoice']))
        ->toThrow(ValidationException::class);
});

it('rembourse partiellement, remet en stock et refuse de rembourser plus que vendu', function () {
    $sale = sell($this->org, $this->session, [['product_id' => $this->product->id, 'quantity' => 3, 'unit_price' => '29.90']], [['method' => 'card', 'amount' => '89.70']]);
    $line = $sale->lines->first();
    $refund = posRun($this->org, fn (PosService $pos) => $pos->refund($sale, $this->session, [$line->id => 1], 'cash', $this->org['manager'], 'Ne convient pas'));

    expect($refund->type)->toBe('refund')->and((string) $refund->total_gross)->toBe('-29.90')->and($refund->refunded_sale_id)->toBe($sale->id);
    inTenant($this->org['organization'], fn () => expect((float) StockLevel::where('product_id', $this->product->id)->value('quantity'))->toBe(8.0));
    expect(fn () => posRun($this->org, fn (PosService $pos) => $pos->refund($sale, $this->session, [$line->id => 3], 'cash', $this->org['manager'], 'x')))->toThrow(ValidationException::class);
    expect(fn () => posRun($this->org, fn (PosService $pos) => $pos->refund($refund, $this->session, [], 'cash', $this->org['manager'], 'x')))->toThrow(ValidationException::class);
});

it('clôture avec un rapport Z figé, numéroté, chaîné et un grand total perpétuel', function () {
    sell($this->org, $this->session, [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => '29.90']], [['method' => 'cash', 'amount' => '29.90']], ['cash_given' => '50']);
    sell($this->org, $this->session, [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => '29.90']], [['method' => 'card', 'amount' => '29.90']]);
    posRun($this->org, fn (PosService $pos) => $pos->cashMovement($this->session, 'out', '100', 'Dépôt en banque', $this->org['manager']));

    $z = posRun($this->org, fn (PosService $pos) => $pos->close($this->session, '79', 'RAS', $this->org['manager']));
    expect($z->number)->toBe('BXL-Z'.now()->year.'-00001')->and((string) $z->expected_cash)->toBe('79.90')
        ->and((string) $z->cash_difference)->toBe('-0.90')->and((string) $z->grand_total)->toBe('59.80')
        ->and($z->report['sales_count'])->toBe(2);

    expect(fn () => sell($this->org, $z, [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => '29.90']], [['method' => 'card', 'amount' => '29.90']]))->toThrow(ValidationException::class);
    expect(fn () => DB::transaction(fn () => DB::table('register_sessions')->where('id', $z->id)->update(['counted_cash' => 79.90])))->toThrow(Exception::class);
    expect(fn () => DB::transaction(fn () => DB::table('cash_movements')->delete()))->toThrow(Exception::class);

    $next = posRun($this->org, fn (PosService $pos) => $pos->open($this->register, '79', $this->org['manager']));
    sell($this->org, $next, [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => '29.90']], [['method' => 'card', 'amount' => '29.90']]);
    $z2 = posRun($this->org, fn (PosService $pos) => $pos->close($next, '79', null, $this->org['manager']));
    expect((string) $z2->grand_total)->toBe('89.70')->and($z2->previous_hash)->toBe($z->hash);
    expect(Artisan::call('pos:verify'))->toBe(0);

    expect(fn () => posRun($this->org, fn (PosService $pos) => [$pos->open($this->register, '0', $this->org['manager']), $pos->open($this->register, '0', $this->org['manager'])]))->toThrow(ValidationException::class);
});

it('détecte une altération des tickets', function () {
    $sale = sell($this->org, $this->session, [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => '29.90']], [['method' => 'card', 'amount' => '29.90']]);
    DB::unprepared('ALTER TABLE pos_sales DISABLE TRIGGER pos_sales_protect');
    DB::table('pos_sales')->where('id', $sale->id)->update(['total_gross' => '9.90']);
    DB::unprepared('ALTER TABLE pos_sales ENABLE TRIGGER pos_sales_protect');
    expect(Artisan::call('pos:verify'))->toBe(1);
});

it('vend un pack de points et accepte le paiement en points des services autorisés', function () {
    inTenant($this->org['organization'], function () {
        app(FeatureManager::class)->set('points', true);
        $this->pack = Product::create(['type' => 'service', 'sku' => 'PK20', 'name' => 'Pack 20', 'price' => 20, 'vat_code' => 'zero', 'points_credit' => 20]);
        $this->svc = Product::create(['type' => 'service', 'sku' => 'SV', 'name' => 'Diagnostic', 'price' => 15, 'vat_code' => 'standard', 'payable_with_points' => true]);
    });
    $customer = salesCustomer($this->org);
    sell($this->org, $this->session, [['product_id' => $this->pack->id, 'quantity' => 1, 'unit_price' => '20']], [['method' => 'card', 'amount' => '20']], [], $customer);
    expect((float) $customer->fresh()->points_balance)->toBe(20.0);

    expect(fn () => sell($this->org, $this->session, [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => '29.90']], [['method' => 'points', 'amount' => '29.90']], [], $customer))->toThrow(ValidationException::class);
    $sale = sell($this->org, $this->session, [['product_id' => $this->svc->id, 'quantity' => 1, 'unit_price' => '15'], ['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => '29.90']],
        [['method' => 'points', 'amount' => '15'], ['method' => 'card', 'amount' => '29.90']], [], $customer);
    expect((float) $customer->fresh()->points_balance)->toBe(5.0);

    posRun($this->org, fn (PosService $pos) => $pos->refund($sale, $this->session, [$sale->lines[0]->id => 1], 'points', $this->org['manager'], 'Annulé'));
    expect((float) $customer->fresh()->points_balance)->toBe(20.0);
});

it('affiche les écrans de caisse et encaisse depuis l\'interface', function () {
    $m = $this->actingAs($this->org['manager']);
    $m->get(route('pos.terminal'))->assertOk()->assertInertia(fn ($p) => $p->component('Pos/Terminal')->where('session.id', $this->session->id));
    $m->post(route('pos.checkout'), [
        'session_id' => $this->session->id, 'document' => 'receipt', 'cash_given' => 50,
        'lines' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => '29.90']],
        'payments' => [['method' => 'cash', 'amount' => '29.90']],
    ])->assertSessionHasNoErrors()->assertRedirect(route('pos.terminal'));
    $sale = inTenant($this->org['organization'], fn () => PosSale::firstOrFail());
    $m->get(route('pos.sales.print', $sale))->assertOk()->assertInertia(fn ($p) => $p->where('sale.duplicate', false));
    $m->get(route('pos.sales.print', $sale))->assertOk()->assertInertia(fn ($p) => $p->where('sale.duplicate', true));
    $m->get(route('pos.sales.show', $sale))->assertOk();
    $m->get(route('pos.sales.index'))->assertOk();
    $m->get(route('pos.sessions.show', $this->session))->assertOk();
    $m->get(route('pos.sessions.index'))->assertOk();
    $m->get(route('pos.sales.export'))->assertOk();
    $m->post(route('pos.sessions.cash', $this->session), ['type' => 'in', 'amount' => 20, 'reason' => 'Monnaie'])->assertSessionHasNoErrors();
    $m->post(route('pos.sessions.close', $this->session), ['counted_cash' => '199.90'])->assertSessionHasNoErrors();
    $m->get(route('pos.sessions.print', $this->session))->assertOk();
    expect($this->session->fresh()->status)->toBe('closed');
});

it('réserve les actions de caisse aux droits et isole les organisations', function () {
    $tech = userWithRole($this->org['organization'], 'technician');
    $this->actingAs($tech)->get(route('pos.terminal'))->assertForbidden();
    $sales = userWithRole($this->org['organization'], 'sales');
    $this->actingAs($sales)->post(route('pos.registers.store'), ['name' => 'X'])->assertForbidden();

    $sale = sell($this->org, $this->session, [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => '29.90']], [['method' => 'card', 'amount' => '29.90']]);
    $other = provisionOrganization('Beta', 'FR');
    inTenant($other['organization'], function () {
        expect(PosSale::count())->toBe(0)->and(Register::count())->toBe(0)->and(RegisterSession::count())->toBe(0)->and(CashMovement::count())->toBe(0);
    });
    $this->actingAs($other['manager'])->get(route('pos.sales.show', $sale))->assertNotFound();
    $this->actingAs($other['manager'])->get(route('pos.sessions.show', $this->session))->assertNotFound();
});
