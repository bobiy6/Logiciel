<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\ResetPasswordNotification;
use App\Modules\Core\Services\AccessGuard;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserController extends Controller
{
    public function __construct(private readonly AccessGuard $guard, private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search'));

        $users = User::query()
            ->with(['roles:id,label', 'stores:id,name'])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'ilike', "%{$search}%")
                ->orWhere('email', 'ilike', "%{$search}%")))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'is_active' => $u->is_active,
                'last_login_at' => $u->last_login_at?->toIso8601String(),
                'roles' => $u->roles->pluck('label'),
                'stores' => $u->stores->pluck('name'),
            ]);

        return Inertia::render('Core/Users/Index', ['users' => $users, 'filters' => ['search' => $search]]);
    }

    public function create(): Response
    {
        return Inertia::render('Core/Users/Form', ['user' => null] + $this->formOptions());
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $roles = Role::forCurrentOrganization()->with('permissions')->whereIn('id', $data['roles'])->get();
        $this->guard->assertCanGrantRoles($request->user(), $roles);

        $user = DB::transaction(function () use ($data, $roles) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'] ?? Str::password(32),
                'is_active' => $data['is_active'] ?? true,
            ]);
            $user->syncRoles($roles);
            $user->stores()->sync($data['stores']);
            $this->audit->log('users.access_changed', $user, null, [
                'roles' => $roles->pluck('name')->sort()->values()->all(),
                'stores' => collect($data['stores'])->map(fn ($id) => (int) $id)->sort()->values()->all(),
            ]);

            return $user;
        });

        if (empty($data['password'])) {
            $this->sendInvitation($user);
        }

        return redirect()->route('users.index')->with('success', empty($data['password'])
            ? 'Utilisateur créé. Une invitation lui a été envoyée par e-mail.'
            : 'Utilisateur créé.');
    }

    public function edit(User $user): Response
    {
        return Inertia::render('Core/Users/Form', [
            'user' => [
                ...$user->only(['id', 'name', 'email', 'is_active']),
                'roles' => $user->roles->pluck('id'),
                'stores' => $user->stores->pluck('id'),
            ],
        ] + $this->formOptions());
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);
        $actor = $request->user();
        $roles = Role::forCurrentOrganization()->with('permissions')->whereIn('id', $data['roles'])->get();

        $currentRoleIds = $user->roles->pluck('id')->sort()->values();
        $newRoleIds = $roles->pluck('id')->sort()->values();
        $rolesChanged = $currentRoleIds->all() !== $newRoleIds->all();

        if ($rolesChanged) {
            $this->guard->assertCanGrantRoles($actor, $roles);
            if (! $roles->contains(fn (Role $r) => $r->isManager())) {
                $this->guard->assertNotLastManager($user, 'L\'organisation doit garder au moins un manager actif.');
            }
        }

        $deactivating = $user->is_active && ! ($data['is_active'] ?? true);
        if ($deactivating) {
            if ($user->is($actor)) {
                throw ValidationException::withMessages(['is_active' => 'Vous ne pouvez pas désactiver votre propre compte.']);
            }
            $this->guard->assertNotLastManager($user, 'Impossible de désactiver le dernier manager actif.');
        }

        // Un non-manager ne peut pas modifier un manager.
        if ($user->isManager() && ! $actor->isManager()) {
            abort(403);
        }

        DB::transaction(function () use ($user, $data, $roles, $rolesChanged, $currentRoleIds, $newRoleIds) {
            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'],
                'is_active' => $data['is_active'] ?? true,
            ]);
            if (! empty($data['password'])) {
                $user->password = $data['password'];
            }
            $user->save();

            $oldStores = $user->stores->pluck('id')->sort()->values()->all();
            $user->stores()->sync($data['stores']);
            $newStores = collect($data['stores'])->map(fn ($id) => (int) $id)->sort()->values()->all();

            if ($rolesChanged) {
                $user->syncRoles($roles);
            }

            if ($rolesChanged || $oldStores !== $newStores) {
                $this->audit->log('users.access_changed', $user,
                    ['roles' => $currentRoleIds->all(), 'stores' => $oldStores],
                    ['roles' => $newRoleIds->all(), 'stores' => $newStores]);
            }
        });

        return redirect()->route('users.index')->with('success', 'Utilisateur mis à jour.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['user' => 'Vous ne pouvez pas supprimer votre propre compte.']);
        }
        if ($user->isManager() && ! $request->user()->isManager()) {
            abort(403);
        }
        $this->guard->assertNotLastManager($user, 'Impossible de supprimer le dernier manager actif.');

        $user->forceFill(['is_active' => false])->save();
        $user->delete();

        return redirect()->route('users.index')->with('success', 'Utilisateur supprimé.');
    }

    public function invite(User $user): RedirectResponse
    {
        $this->sendInvitation($user);

        return back()->with('success', 'Lien d\'accès envoyé à '.$user->email.'.');
    }

    public function export(): StreamedResponse
    {
        $this->audit->log('users.exported');

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Nom', 'E-mail', 'Actif', 'Grades', 'Magasins', 'Dernière connexion'], ';');
            User::query()->with(['roles', 'stores'])->orderBy('name')->each(function (User $u) use ($out) {
                fputcsv($out, [
                    $u->name, $u->email, $u->is_active ? 'oui' : 'non',
                    $u->roles->pluck('label')->implode(', '), $u->stores->pluck('name')->implode(', '),
                    $u->last_login_at?->toDateTimeString(),
                ], ';');
            });
            fclose($out);
        }, 'utilisateurs-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function sendInvitation(User $user): void
    {
        $token = Password::broker()->createToken($user);
        $user->notify(new ResetPasswordNotification($token, invitation: true));
        $this->audit->log('users.invited', $user);
    }

    /** @return array<string, mixed> */
    private function formOptions(): array
    {
        return [
            'roles' => Role::forCurrentOrganization()->orderBy('label')->get(['id', 'name', 'label', 'description']),
            'stores' => Store::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
        ];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?User $user): array
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $orgId = app(TenantContext::class)->organizationId();

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'password' => ['nullable', 'confirmed', PasswordRule::min(10)->letters()->numbers()],
            'is_active' => ['boolean'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['integer', Rule::exists('roles', 'id')->where('organization_id', $orgId)],
            'stores' => ['array'],
            'stores.*' => ['integer', Rule::exists('stores', 'id')->where('organization_id', $orgId)],
        ], [], ['roles' => 'grades', 'stores' => 'magasins']);
    }
}
