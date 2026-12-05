<?php

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\InvoiceLine;
use App\Modules\Sales\Services\InvoiceService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    Storage::fake('local');
    $this->org = provisionOrganization('Ventes');
});

it('crée un brouillon puis émet la facture avec un numéro et une copie figée', function () {
    $customer = salesCustomer($this->org, ['type' => 'individual', 'first_name' => 'Paul', 'last_name' => 'Martin']);

    $this->actingAs($this->org['manager'])->post('/invoices', [
        'customer_id' => $customer->id, 'price_mode' => 'gross', 'vat_regime' => 'normal',
        'lines' => [
            ['description' => 'Remplacement écran', 'quantity' => 1, 'unit_price' => '129', 'vat_code' => 'standard'],
            ['description' => 'Protection verre', 'quantity' => 2, 'unit_price' => '9.95', 'discount_percent' => 10, 'vat_code' => 'standard'],
        ],
    ])->assertRedirect();

    $draft = inTenant($this->org['organization'], fn () => Invoice::firstOrFail());
    expect($draft->number)->toBeNull()->and($draft->status)->toBe('draft')->and((string) $draft->total_gross)->toBe('146.91');

    $this->actingAs($this->org['manager'])->post("/invoices/{$draft->id}/issue")->assertRedirect("/invoices/{$draft->id}");

    inTenant($this->org['organization'], function () use ($draft, $customer) {
        $invoice = $draft->fresh();
        expect($invoice->number)->toBe('BXL-F'.now()->year.'-00001')
            ->and($invoice->status)->toBe('issued')
            ->and($invoice->issue_date->toDateString())->toBe(now()->toDateString())
            ->and($invoice->buyer['name'])->toBe('Paul Martin')
            ->and($invoice->seller['vat_number'])->toBe('BE0403170701')
            ->and($invoice->hash)->toHaveLength(64)
            ->and($invoice->payment_reference)->toMatch('#^\+\+\+\d{3}/\d{4}/\d{5}\+\+\+$#')
            ->and((string) $invoice->total_vat)->toBe('25.50');

        // La copie ne bouge plus si le client change ensuite.
        $customer->update(['last_name' => 'Dupont']);
        expect($invoice->fresh()->buyer['name'])->toBe('Paul Martin');
        expect(AuditLog::where('action', 'invoices.issued')->count())->toBe(1);
    });
});

it('interdit en base toute modification ou suppression d\'une facture émise', function () {
    $invoice = salesInvoice($this->org);

    // Chaque tentative dans un point de sauvegarde : PostgreSQL annule sinon toute la transaction du test.
    $attempt = fn (Closure $sql) => fn () => DB::transaction($sql);

    expect($attempt(fn () => DB::table('invoices')->where('id', $invoice->id)->update(['total_gross' => 1])))->toThrow(QueryException::class, 'modification interdite');
    expect($attempt(fn () => DB::table('invoices')->where('id', $invoice->id)->update(['status' => 'draft'])))->toThrow(QueryException::class);
    expect($attempt(fn () => DB::table('invoices')->where('id', $invoice->id)->delete()))->toThrow(QueryException::class, 'suppression interdite');
    expect($attempt(fn () => DB::table('invoice_lines')->where('invoice_id', $invoice->id)->update(['unit_price' => 1])))->toThrow(QueryException::class);
    expect($attempt(fn () => DB::table('invoice_lines')->where('invoice_id', $invoice->id)->delete()))->toThrow(QueryException::class);
    expect($attempt(fn () => DB::table('invoice_lines')->insert([
        'organization_id' => $invoice->organization_id, 'invoice_id' => $invoice->id, 'description' => 'x', 'vat_code' => 'standard', 'vat_rate' => 21,
    ])))->toThrow(QueryException::class);

    // Le suivi du paiement reste possible.
    DB::table('invoices')->where('id', $invoice->id)->update(['amount_paid' => 10, 'payment_status' => 'partial']);
    expect(DB::table('invoices')->where('id', $invoice->id)->value('payment_status'))->toBe('partial');
});

it('refuse de modifier ou supprimer une facture émise depuis l\'interface', function () {
    $invoice = salesInvoice($this->org);
    $manager = $this->org['manager'];

    $this->actingAs($manager)->get("/invoices/{$invoice->id}/edit")->assertForbidden();
    $this->actingAs($manager)->put("/invoices/{$invoice->id}", ['customer_id' => $invoice->customer_id, 'price_mode' => 'gross', 'vat_regime' => 'normal', 'lines' => []])->assertForbidden();
    $this->actingAs($manager)->delete("/invoices/{$invoice->id}")->assertForbidden();
});

it('numérote les factures sans trou, même après une émission annulée', function () {
    $a = salesInvoice($this->org);
    try {
        DB::transaction(function () {
            salesInvoice($this->org);
            throw new RuntimeException('panne');
        });
    } catch (RuntimeException) {
    }
    $draft = salesInvoice($this->org, issue: false); // un brouillon ne consomme pas de numéro
    $b = salesInvoice($this->org);

    $year = now()->year;
    expect($a->number)->toBe("BXL-F$year-00001")->and($b->number)->toBe("BXL-F$year-00002")->and($draft->fresh()->number)->toBeNull();

    $this->artisan('sales:verify')->assertSuccessful();
});

it('numérote séparément les notes de crédit et chaque magasin', function () {
    $invoice = salesInvoice($this->org);
    $credit = inTenant($this->org['organization'], fn () => app(InvoiceService::class)->cancel($invoice, $this->org['manager'], 'Erreur'));
    expect($credit->number)->toBe('BXL-NC'.now()->year.'-00001');

    $other = inTenant($this->org['organization'], fn () => Store::factory()->create(['code' => 'GAN', 'organization_id' => $this->org['organization']->id]));
    $inGhent = salesInvoice(['store' => $other] + $this->org);
    expect($inGhent->number)->toBe('GAN-F'.now()->year.'-00001');
});

it('annule une facture par une note de crédit et la considère réglée', function () {
    $invoice = salesInvoice($this->org);

    $this->actingAs($this->org['manager'])->post("/invoices/{$invoice->id}/cancel", ['reason' => 'Doublon'])->assertRedirect();

    inTenant($this->org['organization'], function () use ($invoice) {
        $invoice->refresh();
        $credit = Invoice::where('type', 'credit_note')->firstOrFail();
        expect((string) $credit->total_gross)->toBe('121.00')
            ->and($credit->credited_invoice_id)->toBe($invoice->id)
            ->and($invoice->payment_status)->toBe('paid')
            ->and((string) $invoice->amount_credited)->toBe('121.00')
            ->and($invoice->balance())->toBe('0.00')
            ->and($credit->balance())->toBe('0.00'); // imputée sur le solde : rien à rembourser
    });
});

it('crédite partiellement une facture payée et laisse le remboursement à faire', function () {
    $invoice = salesInvoice($this->org, [
        ['description' => 'Écran', 'quantity' => 1, 'unit_price' => '100', 'vat_code' => 'standard'],
        ['description' => 'Batterie', 'quantity' => 1, 'unit_price' => '50', 'vat_code' => 'standard'],
    ]);
    $service = app(InvoiceService::class);
    inTenant($this->org['organization'], fn () => $service->addPayment($invoice, ['amount' => 150, 'method' => 'card'], $this->org['manager']));

    $this->actingAs($this->org['manager'])->post("/invoices/{$invoice->id}/credit-note")->assertRedirect();
    $credit = inTenant($this->org['organization'], fn () => Invoice::where('type', 'credit_note')->firstOrFail());

    // Le client ne rend que la batterie.
    $this->actingAs($this->org['manager'])->put("/invoices/{$credit->id}", [
        'customer_id' => $credit->customer_id, 'price_mode' => 'gross', 'vat_regime' => 'normal',
        'lines' => [['description' => 'Batterie (retour)', 'quantity' => 1, 'unit_price' => '50', 'vat_code' => 'standard']],
        'issue' => true,
    ])->assertRedirect();

    inTenant($this->org['organization'], function () use ($credit, $invoice, $service) {
        $credit->refresh();
        expect($credit->number)->not->toBeNull()->and($credit->balance())->toBe('50.00');
        $service->addPayment($credit, ['amount' => 50, 'method' => 'cash'], $this->org['manager']);
        expect($credit->fresh()->payment_status)->toBe('paid')->and($invoice->fresh()->amount_credited)->toEqual('50.00');
    });
});

it('refuse une note de crédit supérieure au solde créditable', function () {
    $invoice = salesInvoice($this->org);
    $credit = inTenant($this->org['organization'], fn () => app(InvoiceService::class)->draftCreditNote($invoice, $this->org['manager']));

    $this->actingAs($this->org['manager'])->put("/invoices/{$credit->id}", [
        'customer_id' => $credit->customer_id, 'price_mode' => 'gross', 'vat_regime' => 'normal', 'issue' => true,
        'lines' => [['description' => 'Trop', 'quantity' => 2, 'unit_price' => '121', 'vat_code' => 'standard']],
    ])->assertSessionHasErrors('invoice');

    expect(inTenant($this->org['organization'], fn () => $credit->fresh()->status))->toBe('draft');
});

it('suit les paiements partiels et refuse un dépassement du solde', function () {
    $invoice = salesInvoice($this->org);
    $manager = $this->org['manager'];

    $this->actingAs($manager)->post("/invoices/{$invoice->id}/payments", ['amount' => '21', 'method' => 'cash'])->assertSessionHasNoErrors();
    expect(inTenant($this->org['organization'], fn () => $invoice->fresh()->payment_status))->toBe('partial');

    $this->actingAs($manager)->post("/invoices/{$invoice->id}/payments", ['amount' => '200', 'method' => 'card'])->assertSessionHasErrors('amount');
    $this->actingAs($manager)->post("/invoices/{$invoice->id}/payments", ['amount' => '100', 'method' => 'card'])->assertSessionHasNoErrors();

    inTenant($this->org['organization'], function () use ($invoice, $manager) {
        $invoice->refresh();
        expect($invoice->payment_status)->toBe('paid')->and($invoice->paid_at)->not->toBeNull();

        $this->actingAs($manager)->delete('/payments/'.$invoice->payments()->reorder()->latest('id')->first()->id)->assertRedirect();
        expect($invoice->fresh()->payment_status)->toBe('partial')->and($invoice->fresh()->balance())->toBe('100.00');
    });
});

it('applique le plafond légal des paiements en espèces', function () {
    $invoice = salesInvoice($this->org, [['description' => 'PC portable', 'quantity' => 1, 'unit_price' => '3500', 'vat_code' => 'standard']]);

    $this->actingAs($this->org['manager'])->post("/invoices/{$invoice->id}/payments", ['amount' => '3001', 'method' => 'cash'])
        ->assertSessionHasErrors('amount');
    $this->actingAs($this->org['manager'])->post("/invoices/{$invoice->id}/payments", ['amount' => '3000', 'method' => 'cash'])
        ->assertSessionHasNoErrors();
});

it('n\'accepte pas un moyen de paiement désactivé', function () {
    $invoice = salesInvoice($this->org);
    inTenant($this->org['organization'], fn () => app(FeatureManager::class)->set('payment_cash', false));
    app()->forgetScopedInstances();

    $this->actingAs($this->org['manager'])->post("/invoices/{$invoice->id}/payments", ['amount' => '10', 'method' => 'cash'])
        ->assertSessionHasErrors('method');
});

it('applique l\'autoliquidation à un client professionnel d\'un autre pays de l\'UE', function () {
    $customer = salesCustomer($this->org, ['type' => 'company', 'company_name' => 'Tech GmbH', 'vat_number' => 'DE123456789', 'country_code' => 'DE']);
    $invoice = salesInvoice($this->org, [['description' => 'Réparation serveur', 'quantity' => 1, 'unit_price' => '500', 'vat_code' => 'standard']], true, $customer);

    expect($invoice->vat_regime)->toBe('intra_eu')
        ->and($invoice->price_mode)->toBe('net')
        ->and((string) $invoice->total_vat)->toBe('0.00')
        ->and((string) $invoice->total_gross)->toBe('500.00')
        ->and($invoice->mentions[0])->toContain('Autoliquidation')
        ->and(collect($invoice->mentions)->join(' '))->toContain('retard'); // mention B2B belge
});

it('applique la franchise de TVA d\'un magasin non assujetti', function () {
    inTenant($this->org['organization'], fn () => $this->org['store']->update(['vat_subject' => false]));
    $invoice = salesInvoice(['store' => $this->org['store']->fresh()] + $this->org);

    expect($invoice->vat_regime)->toBe('franchise')->and((string) $invoice->total_vat)->toBe('0.00')
        ->and($invoice->mentions[0])->toContain('56bis');
});

it('ajoute les mentions françaises obligatoires pour un client professionnel', function () {
    $fr = provisionOrganization('Atelier Paris', 'FR');
    $customer = salesCustomer($fr, ['type' => 'company', 'company_name' => 'Boulangerie SARL', 'country_code' => 'FR', 'vat_number' => null]);
    $invoice = salesInvoice($fr, [['description' => 'Maintenance', 'quantity' => 1, 'unit_price' => '100', 'vat_code' => 'standard']], true, $customer);

    expect($invoice->number)->toBe('PAR-F'.now()->year.'-00001')
        ->and((string) $invoice->total_vat)->toBe('20.00')
        ->and(collect($invoice->mentions)->join(' '))->toContain('40 €')->toContain('L441-10')
        ->and($invoice->payment_reference)->toBe($invoice->number)
        ->and($invoice->due_date->toDateString())->toBe(now()->addDays(30)->toDateString());
});

it('produit un PDF', function () {
    $invoice = salesInvoice($this->org);
    $response = $this->actingAs($this->org['manager'])->get("/invoices/{$invoice->id}/pdf")->assertOk();

    expect($response->headers->get('content-type'))->toBe('application/pdf')
        ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');
    inTenant($this->org['organization'], fn () => Storage::disk('local')->assertExists($invoice->fresh()->pdf_path));
});

it('ne laisse pas un technicien voir les factures', function () {
    $invoice = salesInvoice($this->org);
    $tech = userWithRole($this->org['organization'], 'technician');

    $this->actingAs($tech)->get('/invoices')->assertForbidden();
    $this->actingAs($tech)->get("/invoices/{$invoice->id}")->assertForbidden();
    $this->actingAs($tech)->post("/invoices/{$invoice->id}/payments", ['amount' => 1, 'method' => 'cash'])->assertForbidden();
});

it('réserve l\'annulation aux grades autorisés', function () {
    $invoice = salesInvoice($this->org);
    $sales = userWithRole($this->org['organization'], 'sales');

    $this->actingAs($sales)->post("/invoices/{$invoice->id}/cancel", ['reason' => 'x'])->assertForbidden();
});

it('n\'efface que les brouillons', function () {
    $draft = salesInvoice($this->org, issue: false);
    $this->actingAs($this->org['manager'])->delete("/invoices/{$draft->id}")->assertRedirect('/invoices');

    expect(inTenant($this->org['organization'], fn () => Invoice::count()))->toBe(0)
        ->and(inTenant($this->org['organization'], fn () => InvoiceLine::count()))->toBe(0);
});
