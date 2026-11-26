<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Permissions\PermissionRegistry;
use App\Modules\Core\Services\AccessGuard;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function __construct(private readonly AccessGuard $guard, private readonly AuditLogger $audit) {}

    public function index(): Response
    {
        return Inertia::render('Core/Roles/Index', [
            'roles' => Role::forCurrentOrganization()
                ->withCount(['users', 'permissions'])
                ->orderByDesc('is_system')->orderBy('label')
                ->get(['id', 'name', 'label', 'description', 'is_system']),
            'totalPermissions' => count(PermissionRegistry::all()),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Core/Roles/Form', ['role' => null, 'modules' => PermissionRegistry::modules()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $this->guard->assertCanGrantPermissions($request->user(), $data['permissions']);

        DB::transaction(function () use ($data) {
            $role = Role::create([
                'name' => $this->uniqueName($data['label']),
                'label' => $data['label'],
                'description' => $data['description'] ?? null,
                'guard_name' => config('auth.defaults.guard'),
            ]);
            $role->syncPermissions($data['permissions']);
            $this->audit->log('roles.created', $role, null, ['label' => $role->label, 'permissions' => collect($data['permissions'])->sort()->values()->all()]);
        });

        return redirect()->route('roles.index')->with('success', 'Grade créé.');
    }

    public function edit(Role $role): Response
    {
        $this->ensureSameOrganization($role);

        return Inertia::render('Core/Roles/Form', [
            'role' => [
                ...$role->only(['id', 'name', 'label', 'description', 'is_system']),
                'permissions' => $role->permissions->pluck('name'),
            ],
            'modules' => PermissionRegistry::modules(),
        ]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $this->ensureSameOrganization($role);

        if ($role->isManager()) {
            throw ValidationException::withMessages(['permissions' => 'Le grade Manager a toujours tous les droits et ne peut pas être modifié.']);
        }

        $data = $this->validated($request);
        $this->guard->assertCanGrantPermissions($request->user(), $data['permissions']);

        $old = ['label' => $role->label, 'description' => $role->description, 'permissions' => $role->permissions->pluck('name')->sort()->values()->all()];
        $new = ['label' => $data['label'], 'description' => $data['description'] ?? null, 'permissions' => collect($data['permissions'])->sort()->values()->all()];

        DB::transaction(function () use ($role, $data, $old, $new) {
            $role->update(['label' => $data['label'], 'description' => $data['description'] ?? null]);
            $role->syncPermissions($data['permissions']);
            $this->audit->log('roles.updated', $role, $old, $new);
        });

        return redirect()->route('roles.index')->with('success', 'Grade mis à jour.');
    }

    public function destroy(Role $role): RedirectResponse
    {
        $this->ensureSameOrganization($role);

        if ($role->is_system) {
            return back()->with('error', 'Ce grade système ne peut pas être supprimé.');
        }

        if ($role->users()->exists()) {
            return back()->with('error', 'Ce grade est encore attribué à des utilisateurs.');
        }

        $snapshot = ['label' => $role->label, 'permissions' => $role->permissions->pluck('name')->sort()->values()->all()];
        $this->audit->log('roles.deleted', $role, $snapshot, null);
        $role->delete();

        return redirect()->route('roles.index')->with('success', 'Grade supprimé.');
    }

    /**
     * Les grades n'ont pas de scope global (voir Role) : vérification explicite.
     */
    private function ensureSameOrganization(Role $role): void
    {
        abort_unless($role->organization_id === app(TenantContext::class)->organizationId(), 404);
    }

    /** @return array{label: string, description?: string|null, permissions: list<string>} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(PermissionRegistry::all())],
        ], [], ['label' => 'nom du grade', 'permissions' => 'droits']);
        $data['permissions'] = array_values(array_unique($data['permissions'] ?? []));

        return $data;
    }

    private function uniqueName(string $label): string
    {
        $base = Str::slug($label, '_') ?: 'grade';
        $name = $base;
        $i = 2;
        while (Role::forCurrentOrganization()->where('name', $name)->exists()) {
            $name = "{$base}_{$i}";
            $i++;
        }

        return $name;
    }
}
