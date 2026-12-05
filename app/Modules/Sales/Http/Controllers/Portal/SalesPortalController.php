<?php

namespace App\Modules\Sales\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Organization;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Quote;
use App\Modules\Sales\Services\DocumentPresenter;
use App\Modules\Sales\Services\PdfRenderer;
use App\Modules\Sales\Services\QuoteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Accès public (par lien secret) aux devis et factures : consultation, PDF,
 * acceptation ou refus d'un devis avec signature. Jamais de coût ni de note interne.
 */
class SalesPortalController extends Controller
{
    public function quote(string $token): Response
    {
        $quote = $this->resolve(Quote::class, $token, 'quotes');
        abort_if($quote->status === 'draft', 404);

        return Inertia::render('Portal/Quote', [
            'token' => $token,
            'document' => DocumentPresenter::present($quote),
            'can_answer' => $quote->canBeAnswered(),
            'customer_name' => $quote->customer->display_name,
            'store' => ['name' => $quote->store->name, 'phone' => $quote->store->phone, 'email' => $quote->store->email],
        ]);
    }

    public function accept(Request $request, string $token, QuoteService $quotes): RedirectResponse
    {
        $quote = $this->resolve(Quote::class, $token, 'quotes');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'signature' => ['required', 'string', 'max:1500000'],
            'terms' => ['accepted'],
        ], ['signature.required' => 'Merci de signer dans le cadre.', 'terms.accepted' => 'Merci de cocher la case d\'acceptation.']);
        $quotes->accept($quote, $data['name'], $data['signature'], $request->ip());

        return back()->with('success', 'Merci ! Votre accord a bien été enregistré. Nous lançons la réparation.');
    }

    public function refuse(Request $request, string $token, QuoteService $quotes): RedirectResponse
    {
        $quote = $this->resolve(Quote::class, $token, 'quotes');
        abort_unless($quote->canBeAnswered(), 403);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $quotes->refuse($quote, $data['reason'] ?? null);

        return back()->with('success', 'Votre réponse a bien été enregistrée. Le magasin va vous recontacter.');
    }

    public function quotePdf(string $token, PdfRenderer $pdf): \Symfony\Component\HttpFoundation\Response
    {
        $quote = $this->resolve(Quote::class, $token, 'quotes');
        abort_if($quote->status === 'draft', 404);

        return response($pdf->render($quote), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.PdfRenderer::filename($quote).'"']);
    }

    public function invoicePdf(string $token, PdfRenderer $pdf): \Symfony\Component\HttpFoundation\Response
    {
        $invoice = $this->resolve(Invoice::class, $token, 'portal');
        abort_if($invoice->isDraft(), 404);

        return response(Storage::disk('local')->get($pdf->stored($invoice)), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.PdfRenderer::filename($invoice).'"']);
    }

    /**
     * @template T of Quote|Invoice
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function resolve(string $class, string $token, string $feature): Quote|Invoice
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{48}$/', $token) === 1, 404);
        $context = app(TenantContext::class);
        $document = $context->withoutTenant(fn () => $class::query()->where('public_token', $token)->first());
        abort_unless($document, 404);

        $organization = $context->withoutTenant(fn () => Organization::find($document->organization_id));
        abort_unless($organization?->is_active, 404);
        $context->set($organization);
        $context->setStore($document->store_id);
        app(FeatureManager::class)->flush();
        abort_unless(app(FeatureManager::class)->enabled($feature), 404);

        return $class::query()->with(['store', 'customer'])->findOrFail($document->id);
    }
}
