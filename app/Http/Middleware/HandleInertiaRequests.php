<?php

namespace App\Http\Middleware;

use App\Modules\Core\Services\FeatureManager;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Données partagées avec toutes les pages. Ne jamais y mettre de donnée sensible :
     * tout ce qui est ici est visible dans le code source de la page.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $context = app(TenantContext::class);

        return [
            ...parent::share($request),
            'app' => ['name' => config('app.name')],
            'auth' => $user && $context->hasTenant() ? [
                'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'theme' => $user->theme ?? 'light'],
                'organization' => ['id' => $context->organizationId(), 'name' => $context->organization()?->name],
                'is_manager' => $user->isManager(),
                'permissions' => $user->getAllPermissions()->pluck('name')->values(),
                'current_store' => $context->store()?->only(['id', 'name', 'code', 'country_code']),
                'stores' => $user->accessibleStores()->map->only(['id', 'name', 'code'])->values(),
                'features' => app(FeatureManager::class)->all(),
            ] : null,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'pos_receipt' => fn () => $request->session()->get('pos_receipt'),
            ],
        ];
    }
}
