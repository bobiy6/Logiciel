<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Quote;
use App\Modules\Sales\Services\DocumentLines;
use App\Modules\Sales\Support\VatRates;
use App\Modules\Sales\Support\VatRegime;
use App\Modules\Workshop\Models\Customer;
use App\Modules\Workshop\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Outils communs aux contrôleurs des devis et des factures.
 */
abstract class SalesController extends Controller
{
    protected static function authorizeStore(User $user, Quote|Invoice $document): void
    {
        abort_unless($user->canAccessStore($document->store_id), 403);
    }

    protected static function currentStore(): Store
    {
        return app(TenantContext::class)->store() ?? abort(409, 'Choisissez un magasin actif.');
    }

    protected function validateDocument(Request $request, array $extra = []): array
    {
        $org = app(TenantContext::class)->organizationId();

        return $request->validate([
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('organization_id', $org)->whereNull('deleted_at')],
            'ticket_id' => ['nullable', 'integer', Rule::exists('tickets', 'id')->where('organization_id', $org)->where('customer_id', $request->integer('customer_id'))],
            'price_mode' => ['required', Rule::in(['gross', 'net'])],
            'vat_regime' => ['required', Rule::in(array_keys(VatRegime::LABELS))],
            'title' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'internal_notes' => ['nullable', 'string', 'max:5000'],
            ...$extra,
            ...DocumentLines::RULES,
        ], [
            'lines.*.description.required' => 'Chaque ligne doit avoir une description.',
            'ticket_id.exists' => 'Ce ticket n\'appartient pas à ce client.',
        ]);
    }

    /** Données communes aux formulaires de devis et de facture. */
    protected function formOptions(Request $request, Store $store): array
    {
        $customer = $request->integer('customer') ? Customer::find($request->integer('customer')) : null;
        $ticket = $request->integer('ticket') ? Ticket::with(['customer', 'device'])->find($request->integer('ticket')) : null;
        $customer ??= $ticket?->customer;

        return [
            'vatRates' => VatRates::options($store),
            'store' => ['country_code' => $store->country_code, 'vat_subject' => (bool) $store->vat_subject, 'name' => $store->name],
            'eu' => VatRegime::EU,
            'regimes' => VatRegime::LABELS,
            'canViewCost' => $request->user()->can('products.view_cost'),
            'preset' => $customer ? [
                'customer' => self::customerOption($customer),
                'ticket' => $ticket ? ['id' => $ticket->id, 'number' => $ticket->number, 'device' => $ticket->device?->label] : null,
                'price_mode' => $customer->type === 'company' ? 'net' : 'gross',
                'vat_regime' => VatRegime::detect($store, $customer),
            ] : null,
        ];
    }

    public static function customerOption(Customer $customer): array
    {
        return [
            'id' => $customer->id, 'display_name' => $customer->display_name, 'type' => $customer->type,
            'email' => $customer->billing_email ?: $customer->email, 'phone' => $customer->phone ?: $customer->mobile,
            'vat_number' => $customer->vat_number, 'city' => $customer->city,
        ];
    }

    /** Lignes d'un document pour le formulaire (avec le coût si l'utilisateur peut le voir). */
    protected static function formLines(Quote|Invoice $document, bool $withCost): array
    {
        return $document->lines->map(fn ($l) => [
            'product_id' => $l->product_id,
            'product_type' => $l->product_type,
            'description' => $l->description,
            'quantity' => (string) (float) $l->quantity,
            'unit_price' => rtrim(rtrim((string) $l->unit_price, '0'), '.') ?: '0',
            'discount_percent' => (string) (float) $l->discount_percent,
            'vat_code' => $l->vat_code,
            'vat_scheme' => $l->vat_scheme,
            'unit_cost' => $withCost ? $l->getRawOriginal('unit_cost') : null,
        ])->all();
    }

    protected static function ticketLink(?Ticket $ticket): ?array
    {
        return $ticket ? ['id' => $ticket->id, 'number' => $ticket->number, 'device' => $ticket->device?->label] : null;
    }
}
