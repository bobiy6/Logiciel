<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $user = request()->user();

        return Inertia::render('Dashboard', [
            'stats' => [
                'stores' => Store::where('is_active', true)->count(),
                'users' => User::where('is_active', true)->count(),
                'roles' => Role::forCurrentOrganization()->count(),
                'actions_today' => $user->can('audit.view')
                    ? AuditLog::query()->where('created_at', '>=', now()->startOfDay())->count()
                    : null,
            ],
            // Chaque module peut ajouter ses indicateurs (service tagué « dashboard.widgets »).
            'widgets' => collect(app()->tagged('dashboard.widgets'))
                ->mapWithKeys(fn ($widget) => $widget->data($user))
                ->filter()
                ->all(),
            'recentActivity' => $user->can('audit.view')
                ? AuditLog::query()->latest('id')->limit(8)->get(['id', 'action', 'user_name', 'subject_label', 'created_at'])
                : [],
        ]);
    }
}
