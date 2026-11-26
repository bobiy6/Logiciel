<?php

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Organization;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Core\Tenancy\TenantContext;

beforeEach(function () {
    $this->a = provisionOrganization('Alpha');
    $this->b = provisionOrganization('Beta', 'FR');
});

it('ne renvoie aucune donnée sans organisation courante (fail-closed)', function () {
    app(TenantContext::class)->clear();

    expect(Store::count())->toBe(0)
        ->and(User::count())->toBe(0)
        ->and(AuditLog::count())->toBe(0)
        ->and(Organization::count())->toBe(0)
        ->and(Role::forCurrentOrganization()->count())->toBe(0);
});

it('ne renvoie que les données de l\'organisation courante', function () {
    inTenant($this->a['organization'], function () {
        expect(Store::pluck('id')->all())->toBe([$this->a['store']->id])
            ->and(User::pluck('id')->all())->toBe([$this->a['manager']->id])
            ->and(Organization::pluck('id')->all())->toBe([$this->a['organization']->id])
            ->and(AuditLog::pluck('organization_id')->unique()->all())->toBe([$this->a['organization']->id])
            ->and(Role::forCurrentOrganization()->pluck('organization_id')->unique()->all())->toBe([$this->a['organization']->id])
            ->and(Store::find($this->b['store']->id))->toBeNull()
            ->and(User::find($this->b['manager']->id))->toBeNull();
    });
});

it('remplit automatiquement organization_id à la création', function () {
    $store = inTenant($this->a['organization'], fn () => Store::factory()->create(['organization_id' => null]));

    expect($store->organization_id)->toBe($this->a['organization']->id);
});

it('refuse d\'écrire dans une autre organisation', function () {
    inTenant($this->a['organization'], fn () => Store::factory()->create(['organization_id' => $this->b['organization']->id]));
})->throws(LogicException::class);

it('refuse de créer une donnée métier sans organisation', function () {
    app(TenantContext::class)->clear();
    Store::factory()->make(['organization_id' => null])->save();
})->throws(LogicException::class);

it('interdit de déplacer une donnée vers une autre organisation', function () {
    inTenant($this->a['organization'], function () {
        $store = Store::first();
        $store->organization_id = $this->b['organization']->id;
        $store->save();
    });
})->throws(LogicException::class);

it('renvoie 404 quand un utilisateur vise un objet d\'une autre organisation', function () {
    $manager = $this->a['manager'];

    $this->actingAs($manager)->get(route('stores.edit', $this->b['store']->id))->assertNotFound();
    $this->actingAs($manager)->get(route('users.edit', $this->b['manager']->id))->assertNotFound();
    $this->actingAs($manager)->put(route('users.update', $this->b['manager']->id), ['name' => 'x'])->assertNotFound();
    $this->actingAs($manager)->delete(route('stores.destroy', $this->b['store']->id))->assertNotFound();

    $roleB = Role::where('organization_id', $this->b['organization']->id)->where('name', 'technician')->first();
    $this->actingAs($manager)->get(route('roles.edit', $roleB))->assertNotFound();
    $this->actingAs($manager)->delete(route('roles.destroy', $roleB))->assertNotFound();
});

it('n\'affiche que les données de l\'organisation dans les listes', function () {
    $this->actingAs($this->a['manager'])->get(route('users.index'))
        ->assertInertia(fn ($page) => $page->component('Core/Users/Index')->has('users.data', 1)
            ->where('users.data.0.email', $this->a['manager']->email));

    $this->actingAs($this->a['manager'])->get(route('stores.index'))
        ->assertInertia(fn ($page) => $page->has('stores', 1)->where('stores.0.code', 'BXL'));

    $this->actingAs($this->a['manager'])->get(route('audit.index'))
        ->assertInertia(fn ($page) => $page->where('logs.data', fn ($logs) => collect($logs)->every(
            fn ($l) => AuditLog::withoutGlobalScopes()->find($l['id'])->organization_id === $this->a['organization']->id
        )));
});

it('refuse d\'attribuer un grade ou un magasin d\'une autre organisation', function () {
    $roleB = Role::where('organization_id', $this->b['organization']->id)->where('name', 'technician')->first();

    $this->actingAs($this->a['manager'])->post(route('users.store'), [
        'name' => 'Intrus', 'email' => 'intrus@example.test', 'roles' => [$roleB->id], 'stores' => [$this->b['store']->id],
    ])->assertSessionHasErrors(['roles.0', 'stores.0']);
});

it('les droits d\'un utilisateur ne viennent que des grades de son organisation', function () {
    $tech = userWithRole($this->a['organization'], 'technician');

    inTenant($this->a['organization'], function () use ($tech) {
        expect($tech->can('tickets.view'))->toBeTrue()
            ->and($tech->can('users.view'))->toBeFalse();
    });

    // Dans le contexte d'une autre organisation, l'utilisateur n'a aucun grade.
    inTenant($this->b['organization'], fn () => expect($tech->fresh()->can('tickets.view'))->toBeFalse());
});
