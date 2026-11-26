<?php

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->org = provisionOrganization('Alpha');
    $this->manager = $this->org['manager'];
    $this->roleId = fn (string $name) => Role::where('organization_id', $this->org['organization']->id)->where('name', $name)->value('id');
});

it('crée un utilisateur et lui envoie une invitation', function () {
    Notification::fake();

    $this->actingAs($this->manager)->post(route('users.store'), [
        'name' => 'Nouveau Tech', 'email' => 'Tech@Example.test',
        'roles' => [($this->roleId)('technician')], 'stores' => [$this->org['store']->id],
    ])->assertRedirect(route('users.index'));

    $user = inTenant($this->org['organization'], fn () => User::where('email', 'tech@example.test')->first());
    expect($user)->not->toBeNull()
        ->and($user->organization_id)->toBe($this->org['organization']->id)
        ->and(inTenant($this->org['organization'], fn () => $user->hasRole('technician')))->toBeTrue();

    Notification::assertSentTo($user, ResetPasswordNotification::class, fn ($n) => $n->invitation);
    expect(AuditLog::withoutGlobalScopes()->where('action', 'users.created')->where('subject_id', $user->id)->exists())->toBeTrue()
        ->and(AuditLog::withoutGlobalScopes()->where('action', 'users.access_changed')->where('subject_id', $user->id)->exists())->toBeTrue();
});

it('n\'enregistre jamais le mot de passe dans le journal d\'audit', function () {
    $this->actingAs($this->manager)->post(route('users.store'), [
        'name' => 'Avec MDP', 'email' => 'mdp@example.test', 'password' => 'MotDePasse123', 'password_confirmation' => 'MotDePasse123',
        'roles' => [($this->roleId)('sales')], 'stores' => [],
    ]);

    $json = AuditLog::withoutGlobalScopes()->get()->toJson();
    expect($json)->not->toContain('MotDePasse123')->not->toContain('"password"');
});

it('refuse une adresse e-mail déjà utilisée, même dans une autre organisation', function () {
    provisionOrganization('Beta', managerEmail: 'pris@example.test');

    $this->actingAs($this->manager)->post(route('users.store'), [
        'name' => 'Doublon', 'email' => 'pris@example.test', 'roles' => [($this->roleId)('sales')],
    ])->assertSessionHasErrors('email');
});

it('empêche un non-manager de s\'attribuer le grade manager', function () {
    $role = Role::where('organization_id', $this->org['organization']->id)->where('name', 'technician')->first();
    inTenant($this->org['organization'], fn () => $role->givePermissionTo(['users.view', 'users.update']));
    $tech = userWithRole($this->org['organization'], 'technician');

    $this->actingAs($tech)->put(route('users.update', $tech), [
        'name' => $tech->name, 'email' => $tech->email, 'is_active' => true,
        'roles' => [($this->roleId)('manager')], 'stores' => [],
    ])->assertSessionHasErrors('roles');

    expect(inTenant($this->org['organization'], fn () => $tech->fresh()->hasRole('manager')))->toBeFalse();
});

it('empêche un non-manager d\'attribuer un grade plus puissant que le sien', function () {
    $role = Role::where('organization_id', $this->org['organization']->id)->where('name', 'technician')->first();
    inTenant($this->org['organization'], fn () => $role->givePermissionTo(['users.view', 'users.create']));
    $tech = userWithRole($this->org['organization'], 'technician');

    $this->actingAs($tech)->post(route('users.store'), [
        'name' => 'Compta', 'email' => 'compta@example.test', 'roles' => [($this->roleId)('accounting')],
    ])->assertSessionHasErrors('roles');
});

it('garde toujours au moins un manager actif', function () {
    $other = userWithRole($this->org['organization'], 'sales');
    $role = Role::where('organization_id', $this->org['organization']->id)->where('name', 'sales')->first();
    inTenant($this->org['organization'], fn () => $role->givePermissionTo(['users.view', 'users.update', 'users.delete']));

    // Retirer le grade manager au seul manager
    $this->actingAs($this->manager)->put(route('users.update', $this->manager), [
        'name' => $this->manager->name, 'email' => $this->manager->email, 'is_active' => true,
        'roles' => [($this->roleId)('sales')], 'stores' => [],
    ])->assertSessionHasErrors('roles');

    // Un non-manager ne peut ni modifier ni supprimer un manager
    $this->actingAs($other)->delete(route('users.destroy', $this->manager))->assertForbidden();
    $this->actingAs($other)->put(route('users.update', $this->manager), [
        'name' => 'Pirate', 'email' => $this->manager->email, 'is_active' => false, 'roles' => [($this->roleId)('manager')],
    ])->assertForbidden();

    expect(inTenant($this->org['organization'], fn () => $this->manager->fresh()->isManager()))->toBeTrue();
});

it('autorise le retrait du grade manager s\'il reste un autre manager', function () {
    $second = userWithRole($this->org['organization'], 'manager');

    $this->actingAs($this->manager)->put(route('users.update', $second), [
        'name' => $second->name, 'email' => $second->email, 'is_active' => true,
        'roles' => [($this->roleId)('sales')], 'stores' => [],
    ])->assertSessionHasNoErrors();

    expect(inTenant($this->org['organization'], fn () => $second->fresh()->isManager()))->toBeFalse();
});

it('empêche un utilisateur de se désactiver ou se supprimer lui-même', function () {
    userWithRole($this->org['organization'], 'manager');

    $this->actingAs($this->manager)->put(route('users.update', $this->manager), [
        'name' => $this->manager->name, 'email' => $this->manager->email, 'is_active' => false,
        'roles' => [($this->roleId)('manager')],
    ])->assertSessionHasErrors('is_active');

    $this->actingAs($this->manager)->delete(route('users.destroy', $this->manager))->assertSessionHasErrors('user');
});

it('supprime (logiquement) un utilisateur et trace la suppression', function () {
    $tech = userWithRole($this->org['organization'], 'technician');

    $this->actingAs($this->manager)->delete(route('users.destroy', $tech))->assertRedirect(route('users.index'));

    expect(User::withoutGlobalScopes()->withTrashed()->find($tech->id)->trashed())->toBeTrue()
        ->and(AuditLog::withoutGlobalScopes()->where('action', 'users.deleted')->where('subject_id', $tech->id)->exists())->toBeTrue();
});

it('exporte les utilisateurs en CSV et trace l\'export', function () {
    $response = $this->actingAs($this->manager)->get(route('users.export'))->assertOk();

    expect($response->streamedContent())->toContain($this->manager->email);
    expect(AuditLog::withoutGlobalScopes()->where('action', 'users.exported')->exists())->toBeTrue();
});

it('limite les magasins visibles d\'un non-manager à ceux qui lui sont assignés', function () {
    $second = inTenant($this->org['organization'], fn () => Store::factory()->create(['organization_id' => $this->org['organization']->id, 'code' => 'LGE']));
    $tech = inTenant($this->org['organization'], function () {
        $u = User::factory()->create(['organization_id' => $this->org['organization']->id]);
        $u->assignRole('technician');
        $u->stores()->attach($this->org['store']->id);

        return $u;
    });

    inTenant($this->org['organization'], function () use ($tech) {
        expect($tech->accessibleStores()->pluck('id')->all())->toBe([$this->org['store']->id])
            ->and($this->manager->accessibleStores()->count())->toBe(2);
    });

    $this->actingAs($tech)->put(route('current-store.update'), ['store_id' => $second->id])->assertForbidden();
});
