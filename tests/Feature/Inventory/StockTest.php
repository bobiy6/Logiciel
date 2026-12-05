<?php

use App\Modules\Core\Models\Store;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\TicketPart;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\Product;
use App\Modules\Sales\Services\InvoiceService;
use App\Modules\Workshop\Models\TicketStatus;
use App\Modules\Workshop\Services\TicketService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    Storage::fake('local');
    $this->org = provisionOrganization('Atelier Stock');
    $this->m = $this->org['manager'];
});

it('trace chaque mouvement et garde le stock égal à la somme des mouvements', function () {
    $p = stockProduct($this->org, 5);
    inTenant($this->org['organization'], function () use ($p) {
        $stock = app(StockService::class);
        $stock->move($p, $this->org['store'], 'sale', -2);
        $stock->adjust($p, $this->org['store'], 10, 'Inventaire annuel', $this->m);
        expect(StockMovement::where('product_id', $p->id)->sum('quantity'))->toEqual(10)
            ->and(StockMovement::where('product_id', $p->id)->latest('id')->first()->balance_after)->toEqual('10.000');
    });
    expect((float) stockLevel($this->org, $p)->quantity)->toBe(10.0);
    expect(Artisan::call('stock:verify'))->toBe(0);
});

it('interdit de modifier ou supprimer un mouvement de stock', function () {
    $p = stockProduct($this->org, 3);
    $id = inTenant($this->org['organization'], fn () => StockMovement::where('product_id', $p->id)->value('id'));
    expect(fn () => DB::transaction(fn () => DB::table('stock_movements')->where('id', $id)->update(['quantity' => 99])))->toThrow(Exception::class);
    expect(fn () => DB::transaction(fn () => DB::table('stock_movements')->where('id', $id)->delete()))->toThrow(Exception::class);
});

it('calcule le coût moyen pondéré à chaque entrée', function () {
    $p = stockProduct($this->org, 10, ['cost_price' => 50]);
    inTenant($this->org['organization'], fn () => app(StockService::class)->move($p, $this->org['store'], 'receipt', 10, ['unit_cost' => '70']));
    expect((float) $p->fresh()->getRawOriginal('cost_price'))->toBe(60.0);
});

it('ignore les articles non suivis en stock', function () {
    $p = stockProduct($this->org, 0, ['track_stock' => false, 'type' => 'service']);
    $m = inTenant($this->org['organization'], fn () => app(StockService::class)->move($p, $this->org['store'], 'sale', -1));
    expect($m)->toBeNull();
});

it('réserve une pièce disponible pour un ticket, sinon la met « à commander »', function () {
    $p = stockProduct($this->org, 1);
    $ticket = makeTicket($this->org);
    $this->actingAs($this->m)->post("/tickets/{$ticket->id}/parts", ['product_id' => $p->id, 'quantity' => 1])->assertRedirect();
    $this->actingAs($this->m)->post("/tickets/{$ticket->id}/parts", ['product_id' => $p->id, 'quantity' => 1])->assertRedirect();

    $statuses = inTenant($this->org['organization'], fn () => TicketPart::where('ticket_id', $ticket->id)->orderBy('id')->pluck('status')->all());
    expect($statuses)->toBe(['reserved', 'awaiting'])
        ->and((float) stockLevel($this->org, $p)->reserved)->toBe(1.0);
});

it('sort la pièce réservée à la facturation du ticket, sans double sortie', function () {
    $p = stockProduct($this->org, 3);
    $ticket = makeTicket($this->org, ['estimated_price' => 200]);
    inTenant($this->org['organization'], function () use ($p, $ticket) {
        app(TenantContext::class)->setStore($this->org['store']);
        app(StockService::class)->addPart($ticket, $p, 1, $this->m);
        $service = app(InvoiceService::class);
        $draft = $service->fromTicket($ticket->fresh(), $this->m);
        // Pièce au prix catalogue + main-d'œuvre = prix estimé moins la pièce.
        expect($draft->lines)->toHaveCount(2)->and((float) $draft->total_gross)->toBe(200.0);
        $service->issue($draft, $this->m);

        expect(TicketPart::where('ticket_id', $ticket->id)->first())->status->toBe('consumed')->invoice_id->not->toBeNull();
    });
    $level = stockLevel($this->org, $p);
    expect((float) $level->quantity)->toBe(2.0)->and((float) $level->reserved)->toBe(0.0);
});

it('sort les pièces réservées à la restitution et les libère si le ticket est abandonné', function () {
    $p = stockProduct($this->org, 4);
    $done = makeTicket($this->org);
    $abandoned = makeTicket($this->org);
    inTenant($this->org['organization'], function () use ($p, $done, $abandoned) {
        app(TenantContext::class)->setStore($this->org['store']);
        $stock = app(StockService::class);
        $stock->addPart($done, $p, 1, $this->m);
        $stock->addPart($abandoned, $p, 2, $this->m);

        app(TicketService::class)->pickup($done->fresh(), null, $this->m);
        $closed = TicketStatus::where('is_closed', true)->where('id', '!=', TicketStatus::pickupStatus()->id)->first();
        app(TicketService::class)->changeStatus($abandoned->fresh(), $closed, $this->m);

        expect(TicketPart::where('ticket_id', $done->id)->value('status'))->toBe('consumed')
            ->and(TicketPart::where('ticket_id', $abandoned->id)->value('status'))->toBe('released');
    });
    $level = stockLevel($this->org, $p);
    expect((float) $level->quantity)->toBe(3.0)->and((float) $level->reserved)->toBe(0.0);
});

it('remet en stock les articles d\'une note de crédit', function () {
    $p = stockProduct($this->org, 2);
    $invoice = salesInvoice($this->org, [['product_id' => $p->id, 'description' => 'Écran', 'quantity' => 1, 'unit_price' => '121', 'vat_code' => 'standard']]);
    expect((float) stockLevel($this->org, $p)->quantity)->toBe(1.0);
    inTenant($this->org['organization'], function () use ($invoice) {
        app(TenantContext::class)->setStore($this->org['store']);
        app(InvoiceService::class)->cancel($invoice, $this->m, 'Retour');
    });
    expect((float) stockLevel($this->org, $p)->quantity)->toBe(2.0);
});

it('corrige et transfère le stock entre magasins avec les bons droits', function () {
    $p = stockProduct($this->org, 5);
    $other = inTenant($this->org['organization'], fn () => Store::create(['code' => 'MAG2', 'name' => 'Second magasin', 'legal_name' => 'Atelier SRL', 'country_code' => 'BE', 'locale' => 'fr_BE', 'timezone' => 'Europe/Brussels']));
    $this->actingAs($this->m)->post("/stock/{$p->id}/transfer", ['to_store_id' => $other->id, 'quantity' => 2])->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($this->m)->post("/stock/{$p->id}/adjust", ['counted' => 1, 'reason' => 'Casse'])->assertSessionHasNoErrors();

    expect((float) stockLevel($this->org, $p)->quantity)->toBe(1.0);
    expect(inTenant($this->org['organization'], fn () => (float) StockLevel::where('store_id', $other->id)->where('product_id', $p->id)->value('quantity')))->toBe(2.0);

    $tech = userWithRole($this->org['organization'], 'technician', ['current_store_id' => $this->org['store']->id]);
    $this->actingAs($tech)->post("/stock/{$p->id}/adjust", ['counted' => 50, 'reason' => 'x'])->assertForbidden();
    $this->actingAs($tech)->get('/stock')->assertOk();
});

it('affiche les pages du stock', function () {
    $p = stockProduct($this->org, 2);
    $this->actingAs($this->m)->get('/stock')->assertOk();
    $this->actingAs($this->m)->get('/stock?view=low')->assertOk();
    $this->actingAs($this->m)->get("/stock/{$p->id}")->assertOk();
    $this->actingAs($this->m)->get('/stock/export')->assertOk();
    $this->actingAs($this->m)->get('/stock/import')->assertOk();
    $this->actingAs($this->m)->get('/labels?products='.$p->id.':3')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Inventory/Labels/Print')->has('labels', 3));
});

it('importe un catalogue avec stock depuis un CSV', function () {
    $csv = "Référence;Désignation;Prix TTC;Prix d'achat;Quantité;Stock minimum;Fournisseur\nBAT-01;Batterie iPhone 11;59,90;18;4;2;PiècesPro\nBAT-02;Batterie iPhone 12;69,90;21;0;1;PiècesPro\n;;;;;;\n";
    $file = UploadedFile::fake()->createWithContent('stock.csv', $csv);
    $res = $this->actingAs($this->m)->post('/stock/import/preview', ['file' => $file])->assertOk();
    $token = $res->viewData('page')['props']['preview']['token'];
    expect($res->viewData('page')['props']['preview']['counts'])->toBe(['new' => 2, 'update' => 0, 'error' => 0]);

    $this->actingAs($this->m)->post('/stock/import', ['token' => $token])->assertRedirect('/stock');
    inTenant($this->org['organization'], function () {
        $p = Product::where('sku', 'BAT-01')->first();
        expect($p)->price->toEqual('59.90')->and($p->supplier->name)->toBe('PiècesPro');
        expect((float) StockLevel::where('product_id', $p->id)->value('quantity'))->toBe(4.0);
    });
});
