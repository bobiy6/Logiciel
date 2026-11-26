<?php

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Role;

beforeEach(function () {
    $this->org = provisionOrganization('Alpha');
    $this->manager = $this->org['manager'];
    $this->role = fn (string $name) => Role::where('organization_id', $this->org['organization']->id)->where('name', $name)->first();
});

it('crée un grade personnalisé avec des droits fins', function () {
    $this->actingAs($this->manager)->post(route('roles.store'), [
        'label' => 'Responsable atelier', 'description' => 'Chef technicien',
        'permissions' => ['tickets.view', 'tickets.assign', 'stock.view'],
    ])->assertRedirect(route('roles.index'));

    $role = ($this->role)('responsable_atelier');
    expect($role)->not->toBeNull()
        ->and($role->organization_id)->toBe($this->org['organization']->id)
        ->and($role->permissions->pluck('name')->sort()->values()->all())->toBe(['stock.view', 'tickets.assign', 'tickets.view'])
        ->and(AuditLog::withoutGlobalScopes()->where('action', 'roles.created')->exists())->toBeTrue();
});

it('refuse un droit inconnu', function () {
    $this->actingAs($this->manager)->post(route('roles.store'), [
        'label' => 'Test', 'permissions' => ['inexistant.view'],
    ])->assertSessionHasErrors('permissions.0');
});

it('modifie les droits d\'un grade et trace l\'avant / après', function () {
    $tech = ($this->role)('technician');

    $this->actingAs($this->manager)->put(route('roles.update', $tech), [
        'label' => 'Technicien', 'permissions' => ['tickets.view'],
    ])->assertRedirect(route('roles.index'));

    expect($tech->fresh()->permissions->pluck('name')->all())->toBe(['tickets.view']);

    $log = AuditLog::withoutGlobalScopes()->where('action', 'roles.updated')->latest('id')->first();
    expect($log->new_values['permissions'])->toBe(['tickets.view'])
        ->and($log->old_values['permissions'])->toContain('tickets.internal_notes');
});

it('protège le grade manager contre la modification et la suppression', function () {
    $manager = ($this->role)('manager');

    $this->actingAs($this->manager)->put(route('roles.update', $manager), ['label' => 'Manager', 'permissions' => []])
        ->assertSessionHasErrors('permissions');
    $this->actingAs($this->manager)->delete(route('roles.destroy', $manager))->assertSessionHas('error');

    expect($manager->fresh()->permissions()->count())->toBeGreaterThan(50);
});

it('refuse de supprimer un grade encore attribué', function () {
    userWithRole($this->org['organization'], 'technician');

    $this->actingAs($this->manager)->delete(route('roles.destroy', ($this->role)('technician')))->assertSessionHas('error');
    expect(($this->role)('technician'))->not->toBeNull();
});

it('supprime un grade inutilisé', function () {
    $this->actingAs($this->manager)->delete(route('roles.destroy', ($this->role)('accounting')))->assertSessionHas('success');
    expect(($this->role)('accounting'))->toBeNull()
        ->and(AuditLog::withoutGlobalScopes()->where('action', 'roles.deleted')->exists())->toBeTrue();
});

it('empêche un non-manager d\'accorder des droits qu\'il n\'a pas', function () {
    $sales = ($this->role)('sales');
    inTenant($this->org['organization'], fn () => $sales->givePermissionTo(['roles.view', 'roles.create', 'roles.update']));
    $user = userWithRole($this->org['organization'], 'sales');

    $this->actingAs($user)->post(route('roles.store'), [
        'label' => 'Super', 'permissions' => ['users.delete'],
    ])->assertSessionHasErrors('permissions');

    $this->actingAs($user)->put(route('roles.update', $sales), [
        'label' => 'Vendeur', 'permissions' => ['users.delete'],
    ])->assertSessionHasErrors('permissions');

    $this->actingAs($user)->post(route('roles.store'), [
        'label' => 'Accueil simple', 'permissions' => ['customers.view'],
    ])->assertSessionHasNoErrors();
});
