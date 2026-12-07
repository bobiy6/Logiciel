<?php

use App\Modules\Core\Models\AuditLog;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->org = provisionOrganization('Alpha');
    $this->tech = userWithRole($this->org['organization'], 'technician', ['password' => 'Secret123456']);
});

it('affiche la page Mon compte à tout utilisateur connecté', function () {
    $this->actingAs($this->tech)->get(route('account.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Core/Account/Edit')
            ->where('account.theme', 'light')
            ->has('themes', 3));
});

it('enregistre le thème choisi et le partage avec toutes les pages', function () {
    $this->actingAs($this->tech)->put(route('account.update'), ['name' => $this->tech->name, 'theme' => 'night'])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($this->tech->fresh()->theme)->toBe('night');

    $this->actingAs($this->tech->fresh())->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-theme="night"', false)
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.theme', 'night'));
});

it('n\'applique pas le thème sombre au thème clair par défaut', function () {
    $this->actingAs($this->tech)->get(route('dashboard'))->assertOk()->assertDontSee('data-theme=', false);
});

it('refuse un thème inconnu', function () {
    $this->actingAs($this->tech)->put(route('account.update'), ['name' => 'X', 'theme' => 'rose'])
        ->assertSessionHasErrors('theme');

    expect($this->tech->fresh()->theme)->toBe('light');
});

it('ne journalise pas un simple changement de thème', function () {
    $before = inTenant($this->org['organization'], fn () => AuditLog::count());
    $this->actingAs($this->tech)->put(route('account.update'), ['name' => $this->tech->name, 'theme' => 'anthracite']);

    expect(inTenant($this->org['organization'], fn () => AuditLog::count()))->toBe($before);
});

it('change le mot de passe avec le mot de passe actuel et le journalise', function () {
    $this->actingAs($this->tech)->put(route('account.password'), [
        'current_password' => 'Secret123456',
        'password' => 'NouveauSecret789',
        'password_confirmation' => 'NouveauSecret789',
    ])->assertSessionHasNoErrors();

    expect(Hash::check('NouveauSecret789', $this->tech->fresh()->password))->toBeTrue()
        ->and(inTenant($this->org['organization'], fn () => AuditLog::where('action', 'account.password_changed')->count()))->toBe(1);
});

it('refuse le changement de mot de passe si le mot de passe actuel est faux', function () {
    $this->actingAs($this->tech)->put(route('account.password'), [
        'current_password' => 'mauvais',
        'password' => 'NouveauSecret789',
        'password_confirmation' => 'NouveauSecret789',
    ])->assertSessionHasErrors('current_password');

    expect(Hash::check('Secret123456', $this->tech->fresh()->password))->toBeTrue();
});

it('exige une connexion', function () {
    $this->get(route('account.edit'))->assertRedirect(route('login'));
});
