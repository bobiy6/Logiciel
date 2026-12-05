<?php

use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Product;
use App\Modules\Sales\Models\Quote;
use App\Modules\Sales\Models\RepairPrice;
use App\Modules\Sales\Notifications\CustomerDocumentMessage;
use App\Modules\Sales\Services\QuoteService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';
require_once __DIR__.'/../Workshop/helpers.php';

beforeEach(function () {
    Storage::fake('local');
    $this->org = provisionOrganization('Devis');
    $this->png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
});

function makeQuote(array $org, array $lines = [['description' => 'Écran', 'quantity' => 1, 'unit_price' => '129', 'vat_code' => 'standard']], array $data = []): Quote
{
    $customer = salesCustomer($org);

    return inTenant($org['organization'], function () use ($org, $lines, $data, $customer) {
        app(TenantContext::class)->setStore($org['store']);

        return app(QuoteService::class)->create($data + ['customer_id' => $customer->id], $lines, $org['store'], $org['manager']);
    });
}

it('crée un devis en un clic depuis la grille de tarifs du ticket', function () {
    $ticket = makeTicket($this->org);
    $price = inTenant($this->org['organization'], fn () => RepairPrice::create(['brand' => 'apple', 'model' => 'iPhone 12', 'label' => 'Remplacement écran', 'price' => '129']));
    inTenant($this->org['organization'], fn () => RepairPrice::create(['brand' => 'Samsung', 'model' => 'S21', 'label' => 'Écran', 'price' => '99']));

    $this->actingAs($this->org['manager'])->getJson("/tickets/{$ticket->id}/repair-prices")
        ->assertOk()->assertJsonCount(1)->assertJsonPath('0.label', 'Remplacement écran');

    $this->actingAs($this->org['manager'])->post("/tickets/{$ticket->id}/quote", ['repair_price_ids' => [$price->id]])->assertRedirect();

    inTenant($this->org['organization'], function () use ($ticket) {
        $quote = Quote::with('lines')->firstOrFail();
        expect($quote->number)->toBe('BXL-D'.now()->year.'-00001')
            ->and($quote->ticket_id)->toBe($ticket->id)
            ->and((string) $quote->total_gross)->toBe('129.00')
            ->and($quote->lines[0]->description)->toContain('Apple iPhone 12');
    });
});

it('envoie le devis par e-mail avec le PDF et un lien d\'acceptation', function () {
    Notification::fake();
    $quote = makeQuote($this->org);

    $this->actingAs($this->org['manager'])->post("/quotes/{$quote->id}/send")->assertRedirect();

    Notification::assertSentOnDemand(CustomerDocumentMessage::class, function ($n) use ($quote) {
        return str_contains($n->data['subject'], $quote->number)
            && str_contains($n->data['action_url'], '/devis/')
            && Storage::disk('local')->exists($n->data['attachment_path']);
    });
    expect(inTenant($this->org['organization'], fn () => $quote->fresh()->status))->toBe('sent');
});

it('permet au client d\'accepter le devis en ligne avec sa signature', function () {
    $ticket = makeTicket($this->org);
    $quote = makeQuote($this->org, data: ['internal_notes' => 'MARGE-SECRETE']);
    inTenant($this->org['organization'], fn () => $quote->forceFill(['status' => 'sent', 'ticket_id' => $ticket->id, 'customer_id' => $ticket->customer_id])->save());
    $token = inTenant($this->org['organization'], fn () => $quote->public_token);

    $page = $this->get("/devis/{$token}")->assertOk();
    $page->assertInertia(fn ($p) => $p->component('Portal/Quote')->where('can_answer', true)->where('document.number', $quote->number));
    expect(json_encode($page->viewData('page')['props']))->not->toContain('MARGE-SECRETE')->not->toContain('unit_cost');

    $this->post("/devis/{$token}/accepter", ['name' => 'Léa Client', 'signature' => $this->png])->assertSessionHasErrors('terms');
    $this->post("/devis/{$token}/accepter", ['name' => 'Léa Client', 'signature' => $this->png, 'terms' => '1'])->assertSessionHasNoErrors();

    inTenant($this->org['organization'], function () use ($quote, $ticket) {
        $quote->refresh();
        expect($quote->status)->toBe('accepted')->and($quote->accepted_by_name)->toBe('Léa Client')->and($quote->signature_path)->not->toBeNull()
            ->and($ticket->notes()->where('type', 'system')->latest('id')->value('body'))->toContain('accepté en ligne');
    });

    // Une seule réponse possible.
    $this->post("/devis/{$token}/refuser", ['reason' => 'trop cher'])->assertForbidden();
});

it('refuse l\'acceptation d\'un devis expiré ou brouillon', function () {
    $quote = makeQuote($this->org, data: ['valid_until' => now()->subDay()->toDateString()]);
    $token = inTenant($this->org['organization'], fn () => $quote->public_token);

    $this->get("/devis/{$token}")->assertNotFound(); // brouillon : pas encore envoyé

    inTenant($this->org['organization'], fn () => $quote->forceFill(['status' => 'sent'])->save());
    $this->get("/devis/{$token}")->assertInertia(fn ($p) => $p->where('can_answer', false));
    $this->post("/devis/{$token}/accepter", ['name' => 'X', 'signature' => $this->png, 'terms' => '1'])->assertSessionHasErrors('quote');
});

it('facture un acompte puis le déduit de la facture finale', function () {
    $quote = makeQuote($this->org, [
        ['description' => 'Carte mère', 'quantity' => 1, 'unit_price' => '300', 'vat_code' => 'standard'],
        ['description' => 'Main-d\'œuvre', 'quantity' => 1, 'unit_price' => '100', 'vat_code' => 'standard'],
    ]);
    inTenant($this->org['organization'], fn () => $quote->forceFill(['status' => 'accepted'])->save());
    $manager = $this->org['manager'];

    $this->actingAs($manager)->post("/quotes/{$quote->id}/invoice", ['percent' => 30])->assertRedirect();
    $deposit = inTenant($this->org['organization'], fn () => Invoice::where('is_deposit', true)->firstOrFail());
    expect((string) $deposit->total_gross)->toBe('120.00');
    $this->actingAs($manager)->post("/invoices/{$deposit->id}/issue")->assertRedirect();

    $this->actingAs($manager)->post("/quotes/{$quote->id}/invoice")->assertRedirect();
    $final = inTenant($this->org['organization'], fn () => Invoice::where('is_deposit', false)->with('lines')->firstOrFail());
    expect((string) $final->total_gross)->toBe('280.00')
        ->and($final->lines->last()->description)->toContain("Déduction de la facture d'acompte");

    $this->actingAs($manager)->post("/invoices/{$final->id}/issue")->assertRedirect();
    expect(inTenant($this->org['organization'], fn () => $quote->fresh()->status))->toBe('invoiced');
});

it('facture un ticket en reprenant le devis accepté', function () {
    $ticket = makeTicket($this->org);
    $quote = makeQuote($this->org);
    inTenant($this->org['organization'], fn () => $quote->forceFill(['status' => 'accepted', 'ticket_id' => $ticket->id, 'customer_id' => $ticket->customer_id])->save());

    $this->actingAs($this->org['manager'])->post("/tickets/{$ticket->id}/invoice")->assertRedirect();

    inTenant($this->org['organization'], fn () => expect(Invoice::firstOrFail())->quote_id->toBe($quote->id)->ticket_id->toBe($ticket->id));
});

it('masque le prix d\'achat aux grades qui n\'y ont pas droit', function () {
    inTenant($this->org['organization'], fn () => Product::create(['name' => 'Écran iPhone 12', 'price' => 129, 'cost_price' => 45]));
    $sales = userWithRole($this->org['organization'], 'sales');
    $accounting = userWithRole($this->org['organization'], 'accounting');

    $this->actingAs($sales)->getJson('/products/lookup?q=iphone')->assertJsonPath('0.cost_price', null);
    $this->actingAs($accounting)->getJson('/products/lookup?q=iphone')->assertJsonPath('0.cost_price', '45.0000');
    $this->actingAs($sales)->get('/products')->assertInertia(fn ($p) => $p->where('products.data.0.cost_price', null));
});

it('relance un devis sans réponse puis le fait expirer', function () {
    Notification::fake();
    $quote = makeQuote($this->org);
    inTenant($this->org['organization'], fn () => $quote->forceFill(['status' => 'sent', 'sent_at' => now()->subDays(8)])->save());

    $this->artisan('sales:send-reminders')->assertSuccessful();
    $this->artisan('sales:send-reminders')->assertSuccessful();
    Notification::assertSentOnDemandTimes(CustomerDocumentMessage::class, 1);

    $this->travel(31)->days();
    $this->artisan('sales:send-reminders')->assertSuccessful();
    expect(inTenant($this->org['organization'], fn () => $quote->fresh()->status))->toBe('expired');
});

it('envoie les rappels de paiement par palier', function () {
    Notification::fake();
    $customer = salesCustomer($this->org, ['type' => 'company', 'company_name' => 'Cabinet Martin']);
    $invoice = salesInvoice($this->org, customer: $customer); // 30 jours pour un professionnel

    $this->travel(38)->days();
    $this->artisan('sales:send-reminders')->assertSuccessful();
    $this->artisan('sales:send-reminders')->assertSuccessful();
    Notification::assertSentOnDemandTimes(CustomerDocumentMessage::class, 1);
    expect(inTenant($this->org['organization'], fn () => $invoice->fresh()->reminder_count))->toBe(1);

    $this->travel(15)->days();
    $this->artisan('sales:send-reminders')->assertSuccessful();
    Notification::assertSentOnDemandTimes(CustomerDocumentMessage::class, 2);
});
