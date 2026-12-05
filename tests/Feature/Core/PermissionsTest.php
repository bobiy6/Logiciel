<?php

use App\Modules\Core\Models\Role;
use App\Modules\Core\Permissions\DefaultRoles;
use App\Modules\Core\Permissions\PermissionRegistry;
use App\Modules\Core\Services\PermissionSynchronizer;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->org = provisionOrganization('Alpha');
});

it('synchronise le catalogue de droits avec la base', function () {
    expect(Permission::pluck('name')->sort()->values()->all())
        ->toBe(collect(PermissionRegistry::all())->sort()->values()->all());
});

it('supprime les droits retirés du catalogue', function () {
    Permission::create(['name' => 'obsolete.view', 'guard_name' => 'web']);
    app(PermissionSynchronizer::class)->syncAll();

    expect(Permission::where('name', 'obsolete.view')->exists())->toBeFalse();
});

it('crée les grades par défaut et donne tous les droits au manager', function () {
    $roles = Role::where('organization_id', $this->org['organization']->id)->pluck('name')->sort()->values()->all();
    expect($roles)->toBe(['accounting', 'manager', 'sales', 'technician']);

    $manager = Role::where('organization_id', $this->org['organization']->id)->where('name', 'manager')->first();
    expect($manager->permissions()->count())->toBe(count(PermissionRegistry::all()))
        ->and($manager->is_system)->toBeTrue();
});

it('redonne au manager les droits ajoutés ensuite au catalogue', function () {
    $manager = Role::where('organization_id', $this->org['organization']->id)->where('name', 'manager')->first();
    inTenant($this->org['organization'], fn () => $manager->revokePermissionTo('users.view'));

    app(PermissionSynchronizer::class)->syncAll();

    expect($manager->fresh()->hasPermissionTo('users.view'))->toBeTrue();
});

it('ne déclare que des droits existants dans les grades par défaut', function () {
    foreach (DefaultRoles::definitions() as $def) {
        if ($def['permissions'] !== '*') {
            foreach ($def['permissions'] as $p) {
                expect(PermissionRegistry::exists($p))->toBeTrue("Droit inconnu : $p");
            }
        }
    }
});

dataset('acces', [
    'technicien → utilisateurs' => ['technician', 'users.index', 403],
    'technicien → grades' => ['technician', 'roles.index', 403],
    'technicien → audit' => ['technician', 'audit.index', 403],
    'technicien → magasins' => ['technician', 'stores.index', 403],
    'vendeur → options' => ['sales', 'features.edit', 403],
    'compta → organisation' => ['accounting', 'organization.edit', 403],
    'compta → tableau de bord' => ['accounting', 'dashboard', 200],
    'manager → utilisateurs' => ['manager', 'users.index', 200],
    'manager → grades' => ['manager', 'roles.index', 200],
    'manager → audit' => ['manager', 'audit.index', 200],
    'manager → magasins' => ['manager', 'stores.index', 200],
    'manager → options' => ['manager', 'features.edit', 200],
    'manager → organisation' => ['manager', 'organization.edit', 200],
]);

it('applique les droits sur les écrans', function (string $role, string $route, int $status) {
    $user = userWithRole($this->org['organization'], $role);
    $this->actingAs($user)->get(route($route))->assertStatus($status);
})->with('acces');

it('applique un droit fin accordé à un grade personnalisé', function () {
    $user = userWithRole($this->org['organization'], 'technician');
    $this->actingAs($user)->get(route('audit.index'))->assertForbidden();

    $role = Role::where('organization_id', $this->org['organization']->id)->where('name', 'technician')->first();
    inTenant($this->org['organization'], fn () => $role->givePermissionTo('audit.view'));

    $this->actingAs($user)->get(route('audit.index'))->assertOk();
    $this->actingAs($user)->get(route('audit.export'))->assertForbidden();
});

it('partage les droits de l\'utilisateur avec l\'interface', function () {
    $user = userWithRole($this->org['organization'], 'technician');

    $this->actingAs($user)->get('/')->assertInertia(fn ($p) => $p
        ->where('auth.is_manager', false)
        ->where('auth.permissions', fn ($perms) => collect($perms)->contains('tickets.view') && ! collect($perms)->contains('users.view')));
});

it('affiche une page « Accès refusé » en français', function () {
    $user = userWithRole($this->org['organization'], 'technician');

    $this->actingAs($user)->get(route('users.index'))
        ->assertForbidden()
        ->assertInertia(fn ($p) => $p->component('Error')->where('status', 403));
});
