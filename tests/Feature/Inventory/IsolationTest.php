<?php

use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Inventory\Models\Buyback;
use App\Modules\Inventory\Models\PurchaseOrder;
use App\Modules\Inventory\Models\PurchaseOrderLine;
use App\Modules\Inventory\Models\PurchaseReceipt;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Inventory\Models\TicketPart;
use App\Modules\Inventory\Services\BuybackService;
use App\Modules\Inventory\Services\PurchaseService;
use App\Modules\Inventory\Services\StockService;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    Storage::fake('local');
    $this->a = provisionOrganization('Alpha');
    $this->b = provisionOrganization('Beta', 'FR');
    $this->supplierB = supplier($this->b);
    $this->productB = stockProduct($this->b, 2, ['supplier_id' => $this->supplierB->id]);
    $ticketB = makeTicket($this->b);
    inTenant($this->b['organization'], function () use ($ticketB) {
        app(TenantContext::class)->setStore($this->b['store']);
        $this->partB = app(StockService::class)->addPart($ticketB, $this->productB, 1, $this->b['manager']);
        $s = app(PurchaseService::class);
        $this->orderB = $s->markOrdered($s->create(['supplier_id' => $this->supplierB->id], [['product_id' => $this->productB->id, 'quantity' => 1]], $this->b['store'], $this->b['manager']), $this->b['manager']);
        $s->receive($this->orderB, [$this->orderB->lines()->value('id') => 1], null, $this->b['manager']);
        $this->buybackB = app(BuybackService::class)->create([
            'seller_name' => 'X', 'seller_address' => 'Y', 'id_type' => 'id_card', 'id_number' => '123', 'description' => 'PC',
            'condition' => 'good', 'purchase_price' => 50, 'payment_method' => 'card',
        ], $this->b['store'], $this->b['manager']);
    });
});

$models = [Supplier::class, StockLevel::class, StockMovement::class, TicketPart::class, PurchaseOrder::class, PurchaseOrderLine::class, PurchaseReceipt::class, Buyback::class];

it('ne montre aucune donnée de stock sans organisation courante', function () use ($models) {
    app(TenantContext::class)->clear();
    foreach ($models as $model) {
        expect($model::count())->toBe(0, $model);
    }
});

it('isole chaque modèle du stock par organisation', function () use ($models) {
    inTenant($this->b['organization'], function () use ($models) {
        foreach ($models as $model) {
            expect($model::count())->toBeGreaterThan(0, $model);
        }
    });
    inTenant($this->a['organization'], function () use ($models) {
        foreach ($models as $model) {
            expect($model::count())->toBe(0, $model);
        }
    });
});

it('renvoie 404 pour le stock, les commandes et les rachats d\'une autre organisation', function () {
    $m = $this->a['manager'];
    $this->actingAs($m)->get("/stock/{$this->productB->id}")->assertNotFound();
    $this->actingAs($m)->post("/stock/{$this->productB->id}/adjust", ['counted' => 0, 'reason' => 'x'])->assertNotFound();
    $this->actingAs($m)->get("/purchases/{$this->orderB->id}")->assertNotFound();
    $this->actingAs($m)->post("/purchases/{$this->orderB->id}/receive", ['quantities' => [1 => 1]])->assertNotFound();
    $this->actingAs($m)->get("/suppliers/{$this->supplierB->id}")->assertNotFound();
    $this->actingAs($m)->delete("/ticket-parts/{$this->partB->id}")->assertNotFound();
    $this->actingAs($m)->get("/buybacks/{$this->buybackB->id}")->assertNotFound();
    $this->actingAs($m)->get("/buybacks/{$this->buybackB->id}/identity")->assertNotFound();
    $this->actingAs($m)->get("/labels?products={$this->productB->id}:1")->assertOk()->assertInertia(fn ($p) => $p->has('labels', 0));
});

it('refuse un article d\'une autre organisation dans une commande', function () {
    $supplierA = supplier($this->a);
    $this->actingAs($this->a['manager'])->post('/purchases', [
        'supplier_id' => $supplierA->id, 'lines' => [['product_id' => $this->productB->id, 'quantity' => 1]],
    ])->assertSessionHasErrors('lines.0.product_id');
});
