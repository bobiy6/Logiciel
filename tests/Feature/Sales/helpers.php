<?php

use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Services\InvoiceService;
use App\Modules\Workshop\Models\Customer;

function salesCustomer(array $org, array $attributes = []): Customer
{
    return inTenant($org['organization'], fn () => Customer::create($attributes + [
        'first_name' => 'Léa', 'last_name' => 'Client', 'email' => 'lea-'.uniqid().'@example.test', 'phone' => '0470000000',
        'street' => 'Rue Haute 1', 'postal_code' => '1000', 'city' => 'Bruxelles', 'country_code' => 'BE',
    ]));
}

/** Facture brouillon (ou émise) avec des lignes simples. */
function salesInvoice(array $org, array $lines = [['description' => 'Écran iPhone', 'quantity' => 1, 'unit_price' => '121', 'vat_code' => 'standard']], bool $issue = true, ?Customer $customer = null): Invoice
{
    $customer ??= salesCustomer($org);

    return inTenant($org['organization'], function () use ($org, $lines, $issue, $customer) {
        app(TenantContext::class)->setStore($org['store']);
        $service = app(InvoiceService::class);
        $invoice = $service->createDraft(['customer_id' => $customer->id], $lines, $org['store'], $org['manager']);

        return $issue ? $service->issue($invoice, $org['manager']) : $invoice;
    });
}
