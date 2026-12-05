<?php

namespace App\Modules\Sales\Services;

use App\Modules\Core\Models\Store;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Quote;
use App\Modules\Sales\Support\SalesSettings;
use App\Modules\Sales\Support\VatRegime;
use App\Modules\Workshop\Models\Customer;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Données d'affichage d'un devis ou d'une facture : utilisées à l'identique par l'écran,
 * le PDF et le portail client. Pour un document émis, on lit uniquement les copies figées.
 * Aucune donnée interne (coûts, notes internes) n'est renvoyée.
 */
class DocumentPresenter
{
    public static function seller(Store $store): array
    {
        $country = $store->country();

        return [
            'name' => $store->name,
            'legal_name' => $store->legal_name,
            'legal_form' => self::formSuffix($store->legal_name ?: $store->name, $store->legal_form),
            'street' => $store->street,
            'postal_code' => $store->postal_code,
            'city' => $store->city,
            'country_code' => $store->country_code,
            'country_name' => $country->name(),
            'company_number' => $store->company_number,
            'company_number_label' => $country->companyNumberLabel(),
            'vat_number' => $store->vat_number,
            'vat_subject' => (bool) $store->vat_subject,
            'email' => $store->email,
            'phone' => $store->phone,
            'website' => $store->website,
            'legal' => collect($country->storeLegalFields())
                ->mapWithKeys(fn ($f) => [$f['key'] => ['label' => $f['label'], 'value' => $store->legal[$f['key']] ?? null]])
                ->filter(fn ($f) => filled($f['value']))->all(),
        ];
    }

    /** Forme juridique à afficher après le nom, sauf si le nom la contient déjà (« Demo SRL » + « SRL »). */
    private static function formSuffix(?string $name, ?string $form): ?string
    {
        $form = trim((string) $form);
        if ($form === '' || preg_match('/(^|\\s)'.preg_quote($form, '/').'$/iu', trim((string) $name))) {
            return null;
        }

        return $form;
    }

    public static function buyer(Customer $customer): array
    {
        return [
            'type' => $customer->type,
            'name' => $customer->type === 'company' && $customer->company_name ? $customer->company_name : $customer->display_name,
            'company_name' => $customer->company_name,
            'legal_form' => self::formSuffix((string) $customer->company_name, $customer->legal_form),
            'contact' => $customer->type === 'company' ? trim("{$customer->first_name} {$customer->last_name}") : null,
            'company_number' => $customer->company_number,
            'vat_number' => $customer->vat_number,
            'street' => $customer->street,
            'postal_code' => $customer->postal_code,
            'city' => $customer->city,
            'country_code' => $customer->country_code,
            'email' => $customer->billing_email ?: $customer->email,
            'phone' => $customer->phone ?: $customer->mobile,
        ];
    }

    /** @return list<string> */
    public static function mentions(Store $store, string $regime, bool $business, bool $margin = false): array
    {
        $country = $store->country();

        return array_values(array_filter([
            $country->vatRegimeMention($regime),
            $margin ? $country->marginSchemeMention() : null,
            ...$country->invoiceMentions($business),
        ]));
    }

    public static function present(Quote|Invoice $doc): array
    {
        $doc->loadMissing(['store', 'customer', 'lines', 'ticket.device']);
        $isInvoice = $doc instanceof Invoice;
        $frozen = $isInvoice && ! $doc->isDraft();
        $business = $doc->customer?->type === 'company';
        $settings = SalesSettings::all();

        $kind = $isInvoice ? $doc->type : 'quote';
        $seller = $frozen ? $doc->seller : self::seller($doc->store);
        $buyer = $frozen ? $doc->buyer : self::buyer($doc->customer);
        $hasMargin = $doc->lines->contains(fn ($l) => $l->vat_scheme === 'margin');
        $mentions = $frozen ? ($doc->mentions ?? []) : ($isInvoice
            ? self::mentions($doc->store, $doc->vat_regime, $business, $hasMargin)
            : array_filter([$doc->store->country()->vatRegimeMention($doc->vat_regime), $hasMargin ? $doc->store->country()->marginSchemeMention() : null]));

        // Régime de la marge : la TVA comprise dans le prix des biens d'occasion n'est jamais montrée au client.
        $visible = array_values(array_filter($doc->vat_breakdown ?? [], fn ($g) => empty($g['margin'])));
        $visibleVat = array_reduce($visible, fn ($c, $g) => $c + (float) $g['vat'], 0.0);

        $data = [
            'kind' => $kind,
            'kind_label' => ['quote' => 'Devis', 'invoice' => $isInvoice && $doc->is_deposit ? "Facture d'acompte" : 'Facture', 'credit_note' => 'Note de crédit'][$kind],
            'is_draft' => $isInvoice ? $doc->isDraft() : $doc->status === 'draft',
            'number' => $doc->number,
            'title' => $doc->title,
            'status' => $doc->status,
            'issue_date' => ($doc->issue_date ?? now())->toDateString(),
            'supply_date' => $isInvoice ? $doc->supply_date?->toDateString() : null,
            'due_date' => $isInvoice ? $doc->due_date?->toDateString() : null,
            'valid_until' => $isInvoice ? null : $doc->valid_until?->toDateString(),
            'seller' => $seller,
            'buyer' => $buyer,
            'price_mode' => $doc->price_mode,
            'vat_regime' => $doc->vat_regime,
            'vat_regime_label' => VatRegime::LABELS[$doc->vat_regime] ?? $doc->vat_regime,
            'lines' => $doc->lines->map(fn ($l) => [
                'description' => $l->description,
                'quantity' => (string) $l->quantity,
                'unit_price' => (string) $l->unit_price,
                'discount_percent' => (string) $l->discount_percent,
                'vat_rate' => (string) $l->vat_rate,
                'margin' => $l->vat_scheme === 'margin',
                'total' => (string) $l->total,
            ])->all(),
            'has_margin' => $hasMargin,
            'total_net' => $hasMargin ? number_format((float) $doc->total_gross - $visibleVat, 2, '.', '') : (string) $doc->total_net,
            'total_vat' => $hasMargin ? number_format($visibleVat, 2, '.', '') : (string) $doc->total_vat,
            'total_gross' => (string) $doc->total_gross,
            'vat_breakdown' => $visible,
            'notes' => $doc->notes,
            'mentions' => array_values($mentions),
            'footer' => $isInvoice ? $settings['invoice_footer'] : $settings['quote_footer'],
            'ticket_number' => $doc->ticket?->number,
            'device' => $doc->ticket?->device?->label,
        ];

        if ($isInvoice) {
            $doc->loadMissing(['quote', 'creditedInvoice']);
            $data += [
                'quote_number' => $doc->quote?->number,
                'credited_number' => $doc->creditedInvoice?->number,
                'credited_date' => $doc->creditedInvoice?->issue_date?->toDateString(),
                'amount_paid' => (string) $doc->amount_paid,
                'amount_credited' => (string) $doc->amount_credited,
                'balance' => $doc->balance(),
                'payment_status' => $doc->payment_status,
                'payment_reference' => $doc->payment_reference,
                'qr' => $doc->type === 'invoice' && ! $doc->isDraft() ? self::paymentQr($seller, $doc) : null,
            ];
        } else {
            $data += [
                'accepted_at' => $doc->accepted_at?->toIso8601String(),
                'accepted_by_name' => $doc->accepted_by_name,
                'refused_at' => $doc->refused_at?->toIso8601String(),
            ];
        }

        return $data;
    }

    /**
     * QR code de virement SEPA (norme EPC) : scanné par l'application bancaire du client.
     */
    public static function paymentQr(array $seller, Invoice $invoice): ?string
    {
        $iban = preg_replace('/\s+/', '', (string) ($seller['legal']['iban']['value'] ?? ''));
        $balance = (float) $invoice->balance();
        if ($iban === '' || $balance <= 0) {
            return null;
        }
        $bic = preg_replace('/\s+/', '', (string) ($seller['legal']['bic']['value'] ?? ''));

        $payload = implode("\n", [
            'BCD', '002', '1', 'SCT', $bic,
            mb_substr($seller['legal_name'] ?: $seller['name'], 0, 70),
            strtoupper($iban),
            'EUR'.number_format($balance, 2, '.', ''),
            '', '',
            mb_substr((string) ($invoice->payment_reference ?: $invoice->number), 0, 140),
        ]);

        return (new QRCode(new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'scale' => 4,
            'outputBase64' => true,
            'eccLevel' => EccLevel::M,
        ])))->render($payload);
    }
}
