<?php

namespace App\Modules\Loyalty\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Loyalty\Models\PointTransaction;
use App\Modules\Loyalty\Services\PointsService;
use App\Modules\Loyalty\Support\CustomerPoints;
use App\Modules\Loyalty\Support\PointsSettings;
use App\Modules\Sales\Models\Product;
use App\Modules\Sales\Services\InvoiceService;
use App\Modules\Workshop\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Points : vue d'ensemble, ajustements manuels, vente de packs, réglages. */
class PointsController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search'));

        return Inertia::render('Loyalty/Index', [
            'customers' => Customer::query()->where('points_balance', '!=', 0)->search($search ?: null)
                ->orderByDesc('points_balance')->paginate(30)->withQueryString()
                ->through(fn (Customer $c) => ['id' => $c->id, 'display_name' => $c->display_name, 'email' => $c->email, 'phone' => $c->phone ?: $c->mobile, 'balance' => (float) $c->points_balance]),
            'transactions' => PointTransaction::with(['customer', 'user:id,name'])->latest('id')->limit(25)->get()
                ->map(fn (PointTransaction $t) => CustomerPoints::present($t) + ['customer' => ['id' => $t->customer_id, 'name' => $t->customer?->display_name]]),
            'stats' => [
                'outstanding' => (float) Customer::query()->sum('points_balance'),
                'holders' => Customer::query()->where('points_balance', '>', 0)->count(),
                'sold_month' => (float) PointTransaction::where('type', 'purchase')->where('created_at', '>=', now()->startOfMonth())->sum('points'),
                'used_month' => abs((float) PointTransaction::where('type', 'use')->where('created_at', '>=', now()->startOfMonth())->sum('points')),
            ],
            'packs' => CustomerPoints::packs(),
            'settings' => PointsSettings::all(),
            'filters' => ['search' => $search],
            'canSettings' => $request->user()->can('settings.update'),
        ]);
    }

    public function adjust(Request $request, Customer $customer, PointsService $points, TenantContext $context): RedirectResponse
    {
        $data = $request->validate([
            'points' => ['required', 'numeric', 'not_in:0', 'min:-999999', 'max:999999'],
            'reason' => ['required', 'string', 'max:255'],
        ], ['reason.required' => 'Le motif est obligatoire.', 'points.not_in' => 'Indiquez un nombre de points.']);
        $points->adjust($customer, $data['points'], $data['reason'], $request->user(), $context->storeId());

        return back()->with('success', 'Solde de points mis à jour : '.PointsService::format($customer->points_balance).' point(s).');
    }

    /** Vente d'un pack : facture brouillon prête à émettre et encaisser (les points sont crédités à l'émission). */
    public function sellPack(Request $request, Customer $customer, InvoiceService $invoices, TenantContext $context): RedirectResponse
    {
        $data = $request->validate(['product_id' => ['required', 'integer']]);
        $pack = Product::where('is_active', true)->where('points_credit', '>', 0)->findOrFail($data['product_id']);
        $store = $context->store() ?? abort(409, 'Choisissez un magasin actif.');
        $invoice = $invoices->createDraft(['customer_id' => $customer->id, 'title' => $pack->name], [[
            'product_id' => $pack->id, 'product_type' => $pack->type, 'description' => $pack->name.' ('.PointsService::format($pack->points_credit).' points)',
            'quantity' => 1, 'unit_price' => (string) $pack->price, 'vat_code' => $pack->vat_code,
        ]], $store, $request->user());

        return redirect()->route('invoices.show', $invoice)->with('success', 'Facture du pack préparée : émettez-la pour créditer les points.');
    }

    public function updateSettings(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'point_value' => ['required', 'numeric', 'min:0.01', 'max:1000'],
            'expiry_months' => ['nullable', 'integer', 'min:1', 'max:120'],
        ]);
        $old = PointsSettings::all();
        PointsSettings::save(['point_value' => number_format((float) $data['point_value'], 2, '.', ''), 'expiry_months' => $data['expiry_months'] ?? null]);
        $audit->log('settings.points_updated', null, $old, PointsSettings::all());

        return back()->with('success', 'Réglages des points enregistrés.');
    }

    public function export(AuditLogger $audit): StreamedResponse
    {
        $audit->log('points.exported');

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Date', 'Client', 'Mouvement', 'Points', 'Solde après', 'Motif', 'Utilisateur'], ';', '"', '');
            PointTransaction::with(['customer', 'user:id,name'])->orderBy('id')->each(function (PointTransaction $t) use ($out) {
                fputcsv($out, [$t->created_at->format('d/m/Y H:i'), $t->customer?->display_name, PointTransaction::TYPES[$t->type] ?? $t->type,
                    number_format((float) $t->points, 2, ',', ''), number_format((float) $t->balance_after, 2, ',', ''), $t->reason, $t->user?->name], ';', '"', '');
            });
            fclose($out);
        }, 'points-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
