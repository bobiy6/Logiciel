<?php

use App\Modules\Inventory\Models\Buyback;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Sales\Models\Product;
use App\Modules\Sales\Services\DocumentPresenter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

const SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

beforeEach(function () {
    Storage::fake('local');
    $this->org = provisionOrganization('Atelier Occasion');
    $this->m = $this->org['manager'];
});

function buybackPayload(array $extra = []): array
{
    return $extra + [
        'seller_name' => 'Paul Vendeur', 'seller_address' => 'Rue Neuve 1, 1000 Bruxelles', 'seller_birth_date' => '1990-05-04',
        'id_type' => 'id_card', 'id_number' => '591-1234567-89', 'id_expires_at' => now()->addYear()->toDateString(),
        'device_type' => 'smartphone', 'brand' => 'Apple', 'model' => 'iPhone 13', 'imei' => '356938035643809',
        'description' => 'Téléphone fonctionnel, petite rayure', 'condition' => 'good',
        'purchase_price' => 200, 'resale_price' => 349, 'payment_method' => 'transfer', 'signature' => SIGNATURE, 'terms' => true,
    ];
}

it('inscrit un rachat au registre, chiffre la pièce d\'identité et met l\'appareil en stock', function () {
    $this->actingAs($this->m)->post('/buybacks', buybackPayload())->assertRedirect()->assertSessionHasNoErrors();

    inTenant($this->org['organization'], function () {
        $b = Buyback::first();
        expect($b->number)->toEndWith('-R'.now()->year.'-00001')
            ->and($b->id_number)->toBe('591-1234567-89')
            ->and(DB::table('buybacks')->value('id_number'))->not->toContain('1234567')
            ->and($b->toArray())->not->toHaveKey('id_number')
            ->and($b->signature_path)->not->toBeNull();
        $product = $b->product;
        expect($product->vat_scheme)->toBe('margin')->and($product->track_stock)->toBeTrue()
            ->and((float) $product->getRawOriginal('cost_price'))->toBe(200.0);
    });
    expect((float) stockLevel($this->org, inTenant($this->org['organization'], fn () => Product::where('vat_scheme', 'margin')->first()))->quantity)->toBe(1.0);
});

it('protège le registre : aucune modification des données ni suppression', function () {
    $this->actingAs($this->m)->post('/buybacks', buybackPayload());
    $id = inTenant($this->org['organization'], fn () => Buyback::value('id'));
    expect(fn () => DB::transaction(fn () => DB::table('buybacks')->where('id', $id)->update(['purchase_price' => 1])))->toThrow(Exception::class);
    expect(fn () => DB::transaction(fn () => DB::table('buybacks')->where('id', $id)->delete()))->toThrow(Exception::class);
    // Les notes de suivi restent modifiables.
    $this->actingAs($this->m)->put("/buybacks/{$id}/notes", ['notes' => 'Écran remplacé'])->assertSessionHasNoErrors();
});

it('refuse un rachat sans signature, avec pièce expirée ou au-delà du plafond d\'espèces', function () {
    $this->actingAs($this->m)->post('/buybacks', buybackPayload(['signature' => '']))->assertSessionHasErrors('signature');
    $this->actingAs($this->m)->post('/buybacks', buybackPayload(['id_expires_at' => now()->subDay()->toDateString()]))->assertSessionHasErrors('id_expires_at');
    $this->actingAs($this->m)->post('/buybacks', buybackPayload(['payment_method' => 'cash', 'purchase_price' => 3500]))->assertSessionHasErrors('purchase_price');
});

it('journalise la consultation de la pièce d\'identité et la réserve au droit dédié', function () {
    $this->actingAs($this->m)->post('/buybacks', buybackPayload());
    $id = inTenant($this->org['organization'], fn () => Buyback::value('id'));
    $this->actingAs($this->m)->get("/buybacks/{$id}/identity")->assertOk()->assertJson(['id_number' => '591-1234567-89']);
    expect(inTenant($this->org['organization'], fn () => DB::table('audit_logs')->where('action', 'buybacks.identity_viewed')->count()))->toBe(1);

    $tech = userWithRole($this->org['organization'], 'technician', ['current_store_id' => $this->org['store']->id]);
    $this->actingAs($tech)->get("/buybacks/{$id}/identity")->assertForbidden();
    // Page de détail : jamais le numéro en clair dans les données envoyées.
    $this->actingAs($this->m)->get("/buybacks/{$id}")->assertOk()->assertDontSee('1234567');
});

it('revend sous le régime de la marge : TVA sur la marge seulement, jamais affichée', function () {
    $this->actingAs($this->m)->post('/buybacks', buybackPayload());
    $product = inTenant($this->org['organization'], fn () => Product::where('vat_scheme', 'margin')->first());
    $invoice = salesInvoice($this->org, [['product_id' => $product->id, 'description' => $product->name, 'quantity' => 1, 'unit_price' => '349', 'vat_code' => 'standard']]);

    // Marge 149 € TVAC → TVA = 149 × 21 / 121 = 25,86 €.
    expect((float) $invoice->total_gross)->toBe(349.0)->and((float) $invoice->total_vat)->toBe(25.86)
        ->and($invoice->lines->first()->vat_scheme)->toBe('margin')
        ->and(collect($invoice->mentions)->join(' '))->toContain('marge');

    inTenant($this->org['organization'], function () use ($invoice, $product) {
        $doc = DocumentPresenter::present($invoice->fresh());
        expect($doc['has_margin'])->toBeTrue()->and($doc['vat_breakdown'])->toBe([])->and($doc['total_vat'])->toBe('0.00');
        expect(Buyback::first()->status)->toBe('sold')->and(Buyback::first()->sold_invoice_id)->toBe($invoice->id);
        expect(StockLevel::where('product_id', $product->id)->value('quantity'))->toEqual('0.000');
    });
    expect(Artisan::call('sales:verify'))->toBe(0);
});

it('mélange article neuf et occasion sur une même facture', function () {
    $this->actingAs($this->m)->post('/buybacks', buybackPayload(['purchase_price' => 100]));
    $used = inTenant($this->org['organization'], fn () => Product::where('vat_scheme', 'margin')->first());
    $invoice = salesInvoice($this->org, [
        ['product_id' => $used->id, 'description' => 'iPhone occasion', 'quantity' => 1, 'unit_price' => '221', 'vat_code' => 'standard'],
        ['description' => 'Coque', 'quantity' => 1, 'unit_price' => '24.20', 'vat_code' => 'standard'],
    ]);
    // Neuf : 24,20 TVAC → 4,20 de TVA ; occasion : marge 121 → 21,00 de TVA.
    expect((float) $invoice->total_vat)->toBe(25.2)->and((float) $invoice->total_gross)->toBe(245.2);
    inTenant($this->org['organization'], function () use ($invoice) {
        $doc = DocumentPresenter::present($invoice->fresh());
        expect($doc['total_vat'])->toBe('4.20')->and($doc['vat_breakdown'])->toHaveCount(1);
    });
});

it('exporte le registre et affiche les pages des rachats', function () {
    $this->actingAs($this->m)->post('/buybacks', buybackPayload());
    $id = inTenant($this->org['organization'], fn () => Buyback::value('id'));
    $csv = $this->actingAs($this->m)->get('/buybacks/export')->assertOk()->streamedContent();
    expect($csv)->toContain('-R'.now()->year.'-00001')->toContain('591-1234567-89');
    foreach (['/buybacks', '/buybacks/create', "/buybacks/{$id}", "/buybacks/{$id}/print", "/labels?buyback={$id}", "/buybacks/{$id}/file/signature"] as $url) {
        $this->actingAs($this->m)->get($url)->assertOk();
    }
});
