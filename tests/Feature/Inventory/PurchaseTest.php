<?php

use App\Modules\Inventory\Models\PurchaseOrder;
use App\Modules\Inventory\Models\TicketPart;
use App\Modules\Inventory\Services\PurchaseService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Inventory\Support\InventorySettings;
use App\Modules\Workshop\Models\TicketStatus;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    Storage::fake('local');
    $this->org = provisionOrganization('Atelier Achats');
    $this->m = $this->org['manager'];
    $this->supplier = supplier($this->org);
});

it('numérote les commandes sans trou et calcule le total', function () {
    $p = stockProduct($this->org, 0, ['supplier_id' => $this->supplier->id]);
    $this->actingAs($this->m)->post('/purchases', [
        'supplier_id' => $this->supplier->id,
        'lines' => [['product_id' => $p->id, 'quantity' => 3, 'unit_cost' => '40.50']],
    ])->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($this->m)->post('/purchases', ['supplier_id' => $this->supplier->id, 'lines' => [['product_id' => $p->id, 'quantity' => 1]]]);

    $orders = inTenant($this->org['organization'], fn () => PurchaseOrder::orderBy('id')->get());
    expect($orders->pluck('number')->map(fn ($n) => substr($n, -12))->all())->toBe(['CF'.now()->year.'-00001', 'CF'.now()->year.'-00002'])
        ->and((float) $orders[0]->total_net)->toBe(121.5);
});

it('réceptionne en partie puis totalement, met à jour le stock et le coût', function () {
    $p = stockProduct($this->org, 0, ['supplier_id' => $this->supplier->id, 'cost_price' => null]);
    $order = inTenant($this->org['organization'], function () use ($p) {
        $s = app(PurchaseService::class);
        $o = $s->create(['supplier_id' => $this->supplier->id], [['product_id' => $p->id, 'quantity' => 5, 'unit_cost' => 30]], $this->org['store'], $this->m);

        return $s->markOrdered($o, $this->m);
    });
    expect($order->expected_at->toDateString())->toBe(now()->addDays(3)->toDateString());
    $lineId = inTenant($this->org['organization'], fn () => $order->lines()->value('id'));

    $this->actingAs($this->m)->post("/purchases/{$order->id}/receive", ['quantities' => [$lineId => 2]])->assertSessionHasNoErrors();
    expect($order->fresh()->status)->toBe('partial');
    $this->actingAs($this->m)->post("/purchases/{$order->id}/receive", ['quantities' => [$lineId => 4]])->assertSessionHasErrors();
    $this->actingAs($this->m)->post("/purchases/{$order->id}/receive", ['quantities' => [$lineId => 3], 'delivery_note' => 'BL-778'])->assertSessionHasNoErrors();

    expect($order->fresh()->status)->toBe('received')
        ->and((float) stockLevel($this->org, $p)->quantity)->toBe(5.0)
        ->and((float) $p->fresh()->getRawOriginal('cost_price'))->toBe(30.0);
});

it('commande les pièces d\'un ticket et les réserve à la réception, puis fait avancer le ticket', function () {
    $p = stockProduct($this->org, 0, ['supplier_id' => $this->supplier->id]);
    $ticket = makeTicket($this->org);
    $repair = inTenant($this->org['organization'], fn () => TicketStatus::where('name', 'En réparation')->first());
    inTenant($this->org['organization'], fn () => InventorySettings::save(['parts_received_status_id' => $repair->id]));

    $this->actingAs($this->m)->post("/tickets/{$ticket->id}/parts", ['product_id' => $p->id, 'quantity' => 1]);
    $this->actingAs($this->m)->post("/tickets/{$ticket->id}/parts/order")->assertSessionHasNoErrors();

    [$part, $order] = inTenant($this->org['organization'], fn () => [TicketPart::where('ticket_id', $ticket->id)->first(), PurchaseOrder::first()]);
    expect($part->status)->toBe('ordered')->and($order->status)->toBe('draft');

    $this->actingAs($this->m)->post("/purchases/{$order->id}/ordered")->assertSessionHasNoErrors();
    $lineId = inTenant($this->org['organization'], fn () => $order->lines()->value('id'));
    $this->actingAs($this->m)->post("/purchases/{$order->id}/receive", ['quantities' => [$lineId => 1]])->assertSessionHasNoErrors();

    inTenant($this->org['organization'], function () use ($ticket, $repair) {
        $t = $ticket->fresh();
        expect(TicketPart::where('ticket_id', $t->id)->value('status'))->toBe('reserved')
            ->and($t->status_id)->toBe($repair->id)
            ->and($t->notes()->where('type', 'system')->where('body', 'like', 'Pièce reçue%')->exists())->toBeTrue();
    });
    expect((float) stockLevel($this->org, $p)->reserved)->toBe(1.0);
});

it('suggère les articles sous le seuil et prépare les commandes par fournisseur', function () {
    $p = stockProduct($this->org, 1, ['supplier_id' => $this->supplier->id]);
    $other = supplier($this->org, ['name' => 'Autre fournisseur']);
    $q = stockProduct($this->org, 0, ['supplier_id' => $other->id]);
    inTenant($this->org['organization'], function () use ($p) {
        app(StockService::class)->level($p, $this->org['store'])->update(['min_quantity' => 3, 'reorder_quantity' => 10]);
    });
    $ticket = makeTicket($this->org);
    $this->actingAs($this->m)->post("/tickets/{$ticket->id}/parts", ['product_id' => $q->id, 'quantity' => 2]);

    $items = inTenant($this->org['organization'], fn () => app(PurchaseService::class)->suggestions($this->org['store']));
    expect($items->firstWhere('product_id', $p->id)['quantity'])->toEqual(10)
        ->and($items->firstWhere('product_id', $q->id)['quantity'])->toEqual(2);

    $this->actingAs($this->m)->post('/purchases/suggestions', ['items' => $items->map(fn ($i) => ['product_id' => $i['product_id'], 'quantity' => $i['quantity']])->all()])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect(inTenant($this->org['organization'], fn () => PurchaseOrder::count()))->toBe(2)
        ->and(inTenant($this->org['organization'], fn () => TicketPart::where('ticket_id', $ticket->id)->value('status')))->toBe('ordered');
});

it('n\'annule pas une commande déjà reçue en partie', function () {
    $p = stockProduct($this->org, 0, ['supplier_id' => $this->supplier->id]);
    $order = inTenant($this->org['organization'], function () use ($p) {
        $s = app(PurchaseService::class);
        $o = $s->markOrdered($s->create(['supplier_id' => $this->supplier->id], [['product_id' => $p->id, 'quantity' => 2]], $this->org['store'], $this->m), $this->m);
        $s->receive($o, [$o->lines()->value('id') => 1], null, $this->m);

        return $o;
    });
    $this->actingAs($this->m)->post("/purchases/{$order->id}/cancel")->assertSessionHasErrors();
});

it('affiche les pages des achats et des fournisseurs', function () {
    $p = stockProduct($this->org, 0, ['supplier_id' => $this->supplier->id]);
    $order = inTenant($this->org['organization'], fn () => app(PurchaseService::class)->create(['supplier_id' => $this->supplier->id], [['product_id' => $p->id, 'quantity' => 2]], $this->org['store'], $this->m));
    foreach (['/purchases', '/purchases/create', '/purchases/suggestions', "/purchases/{$order->id}", "/purchases/{$order->id}/edit", "/purchases/{$order->id}/print", '/suppliers', "/suppliers/{$this->supplier->id}", '/inventory/settings'] as $url) {
        $this->actingAs($this->m)->get($url)->assertOk();
    }
});
