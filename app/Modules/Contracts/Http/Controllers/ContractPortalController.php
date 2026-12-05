<?php

namespace App\Modules\Contracts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Contracts\Models\Contract;
use App\Modules\Contracts\Services\ContractPdf;
use App\Modules\Contracts\Support\CustomerContracts;
use App\Modules\Core\Models\Organization;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Core\Tenancy\TenantContext;
use Inertia\Inertia;
use Inertia\Response;

/** Consultation publique d'un contrat par lien secret (jamais les notes internes). */
class ContractPortalController extends Controller
{
    public function show(string $token): Response
    {
        $c = $this->resolve($token);

        return Inertia::render('Portal/Contract', [
            'token' => $token,
            'contract' => CustomerContracts::present($c) + ['description' => $c->description, 'duration_months' => $c->duration_months, 'notice_days' => $c->notice_days],
            'usages' => $c->usages->map(fn ($u) => ['id' => $u->id, 'used_on' => $u->used_on->toDateString(), 'minutes' => $u->minutes, 'description' => $u->description]),
            'customer_name' => $c->customer?->display_name,
            'store' => ['name' => $c->store->name, 'phone' => $c->store->phone, 'email' => $c->store->email],
        ]);
    }

    public function pdf(string $token, ContractPdf $pdf): \Symfony\Component\HttpFoundation\Response
    {
        $c = $this->resolve($token);

        return response($pdf->render($c), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.ContractPdf::filename($c).'"']);
    }

    private function resolve(string $token): Contract
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{48}$/', $token) === 1, 404);
        $context = app(TenantContext::class);
        $contract = $context->withoutTenant(fn () => Contract::query()->where('public_token', $token)->first());
        abort_unless($contract, 404);
        $organization = $context->withoutTenant(fn () => Organization::find($contract->organization_id));
        abort_unless($organization?->is_active, 404);
        $context->set($organization);
        $context->setStore($contract->store_id);
        app(FeatureManager::class)->flush();
        abort_unless(app(FeatureManager::class)->enabled('portal') && app(FeatureManager::class)->enabled('contracts'), 404);

        return Contract::query()->with(['store', 'customer', 'usages'])->findOrFail($contract->id);
    }
}
