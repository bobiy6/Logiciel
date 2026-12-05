<?php

use App\Modules\Sales\Services\InvoiceService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    Storage::fake('local');
    $this->org = provisionOrganization('Compta');
    $this->invoice = salesInvoice($this->org, [
        ['description' => 'Main-d\'œuvre', 'product_type' => 'service', 'quantity' => 1, 'unit_price' => '60.50', 'vat_code' => 'standard'],
        ['description' => 'Livre', 'quantity' => 1, 'unit_price' => '10.60', 'vat_code' => 'reduced'],
    ]);
    inTenant($this->org['organization'], fn () => app(InvoiceService::class)->addPayment($this->invoice, ['amount' => '71.10', 'method' => 'card'], $this->org['manager']));
});

it('affiche la synthèse TVA de la période', function () {
    $this->actingAs($this->org['manager'])->get('/accounting')->assertOk()
        ->assertInertia(fn ($p) => $p->component('Sales/Accounting/Index')
            ->where('summary.counts.invoices', 1)
            ->where('summary.totals.gross', 71.1)
            ->where('summary.vat.0.rate', '21.00')
            ->where('summary.vat.0.base', 50)
            ->where('summary.vat.0.vat', 10.5)
            ->where('summary.payments.0.method', 'card'));
});

it('exporte un FEC équilibré', function () {
    $fec = $this->actingAs($this->org['manager'])->get('/accounting/export/fec')->assertOk()->getContent();
    $rows = array_map(fn ($l) => explode('|', $l), array_filter(explode("\r\n", $fec)));

    expect($rows[0])->toHaveCount(18)->and($rows[0][0])->toBe('JournalCode');
    $data = array_slice($rows, 1);
    $debit = array_sum(array_map(fn ($r) => (float) str_replace(',', '.', $r[11]), $data));
    $credit = array_sum(array_map(fn ($r) => (float) str_replace(',', '.', $r[12]), $data));
    expect(round($debit, 2))->toBe(round($credit, 2))->and(round($debit, 2))->toBe(142.2); // facture + règlement

    expect($fec)->toContain('700000|')->toContain('451000|')->toContain('580000|'); // comptes belges (PCMN)
});

it('exporte le journal des ventes en CSV', function () {
    $csv = $this->actingAs($this->org['manager'])->get('/accounting/export/journal')->assertOk()->getContent();

    expect($csv)->toContain($this->invoice->number)->toContain('71,10');
});

it('réserve la comptabilité aux grades autorisés', function () {
    $tech = userWithRole($this->org['organization'], 'technician');
    $sales = userWithRole($this->org['organization'], 'sales');

    $this->actingAs($tech)->get('/accounting')->assertForbidden();
    $this->actingAs($sales)->get('/accounting/export/fec')->assertForbidden();
});

it('vérifie un numéro de TVA avec VIES', function () {
    Http::fake(['ec.europa.eu/*' => Http::response(['isValid' => true, 'name' => 'ACME SA', 'address' => "Rue X 1\n1000 Bruxelles"])]);

    $this->actingAs($this->org['manager'])->postJson('/customers/vat-check', ['vat_number' => 'BE 0403.170.701'])
        ->assertOk()->assertJson(['valid' => true, 'name' => 'ACME SA', 'address' => 'Rue X 1 1000 Bruxelles']);

    Http::assertSent(fn ($r) => str_contains($r->url(), '/ms/BE/vat/0403170701'));
});
