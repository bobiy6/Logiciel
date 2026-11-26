<?php

namespace App\Modules\Core\Http\Middleware;

use App\Modules\Core\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Après authentification : fixe l'organisation et le magasin courants à partir de
 * l'utilisateur connecté. Déconnecte un utilisateur désactivé ou d'une organisation suspendue.
 */
class SetTenantContext
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        $organization = $this->context->withoutTenant(fn () => $user->organization()->first());

        if (! $user->is_active || ! $organization || ! $organization->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'Ce compte est désactivé.']);
        }

        $this->context->set($organization);
        $user->unsetRelation('roles')->unsetRelation('permissions');

        $stores = $user->accessibleStores();
        $store = $stores->firstWhere('id', $user->current_store_id) ?? $stores->first();
        $this->context->setStore($store);

        if ($store && $store->id !== $user->current_store_id) {
            $user->forceFill(['current_store_id' => $store->id])->saveQuietly();
        }

        app()->setLocale(substr($user->locale ?? $store?->locale ?? $organization->locale, 0, 2));

        return $next($request);
    }
}
