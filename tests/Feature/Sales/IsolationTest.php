<?php

use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\Product;
use App\Modules\Sales\Models\Quote;
use App\Modules\Sales\Models\QuoteLine;
use App\Modules\Sales\Models\RepairPrice;
use App\Modules\Sales\Services\InvoiceService;
use App\Modules\Sales\Services\QuoteService;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    Storage::fake('local');
    $this->a = provisionOrganization('Alpha');
    $this->b = provisionOrganization('Beta', 'FR');
    $this->invoiceB = salesInvoice($this->b);
    inTenant($this->b['organization'], function () {
        app(TenantContext::class)->setStore($this->b['store']);
        $this->paymentB = app(InvoiceService::class)->addPayment($this->invoiceB, ['amount' => 1, 'method' => 'card'], $this->b['manager']);
        $this->quoteB = app(QuoteService::class)->create(['customer_id' => $this->invoiceB->customer_id], [['description' => 'x', 'quantity' => 1, 'unit_price' => 1, 'vat_code' => 'standard']], $this->b['store'], $this->b['manager']);
        $this->productB = Product::create(['name' => 'Pièce B', 'price' => 10]);
        $this->priceB = RepairPrice::create(['brand' => 'Apple', 'label' => 'Écran', 'price' => 10]);
    });
});

$models = [Product::class, RepairPrice::class, Quote::class, QuoteLine::class, Invoice::class, InvoiceLine::class, Payment::class];

it('ne montre aucune donnée de vente sans organisation courante', function () use ($models) {
    app(TenantContext::class)->clear();
    foreach ($models as $model) {
        expect($model::count())->toBe(0, $model);
    }
});

it('isole chaque modèle des ventes par organisation', function () use ($models) {
    inTenant($this->a['organization'], function () use ($models) {
        foreach ($models as $model) {
            expect($model::count())->toBe(0, $model);
        }
    });
});

it('renvoie 404 pour les documents d\'une autre organisation', function () {
    $m = $this->a['manager'];
    $this->actingAs($m)->get("/invoices/{$this->invoiceB->id}")->assertNotFound();
    $this->actingAs($m)->get("/invoices/{$this->invoiceB->id}/pdf")->assertNotFound();
    $this->actingAs($m)->post("/invoices/{$this->invoiceB->id}/payments", ['amount' => 1, 'method' => 'cash'])->assertNotFound();
    $this->actingAs($m)->delete("/payments/{$this->paymentB->id}")->assertNotFound();
    $this->actingAs($m)->get("/quotes/{$this->quoteB->id}")->assertNotFound();
    $this->actingAs($m)->put("/products/{$this->productB->id}", ['type' => 'goods', 'name' => 'pirate', 'price' => 1, 'vat_code' => 'standard'])->assertNotFound();
    $this->actingAs($m)->delete("/repair-prices/{$this->priceB->id}")->assertNotFound();
});

it('refuse un article d\'une autre organisation dans une ligne', function () {
    $customer = salesCustomer($this->a);

    $this->actingAs($this->a['manager'])->post('/invoices', [
        'customer_id' => $customer->id, 'price_mode' => 'gross', 'vat_regime' => 'normal',
        'lines' => [['product_id' => $this->productB->id, 'description' => 'x', 'quantity' => 1, 'unit_price' => 1, 'vat_code' => 'standard']],
    ])->assertSessionHasErrors('lines.0.product_id');

    $this->actingAs($this->a['manager'])->post('/invoices', [
        'customer_id' => $this->invoiceB->customer_id, 'price_mode' => 'gross', 'vat_regime' => 'normal', 'lines' => [],
    ])->assertSessionHasErrors('customer_id');
});

it('donne accès au PDF d\'une facture par son lien secret uniquement', function () {
    $token = inTenant($this->b['organization'], fn () => $this->invoiceB->public_token);

    $this->get("/facture/{$token}")->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get('/facture/'.str_repeat('x', 48))->assertNotFound();
});
