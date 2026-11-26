<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\AuditLog;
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
            ],
            'recentActivity' => $user->can('audit.view')
                ? AuditLog::query()->latest('id')->limit(8)->get(['id', 'action', 'user_name', 'subject_label', 'created_at'])
                : [],
        ]);
    }
}
