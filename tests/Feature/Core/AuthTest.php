<?php

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

beforeEach(function () {
    $this->org = provisionOrganization('Alpha', managerEmail: 'boss@example.test');
});

it('affiche la page de connexion', function () {
    $this->get('/login')->assertOk()->assertInertia(fn ($p) => $p->component('Auth/Login'));
});

it('redirige un invité vers la connexion', function () {
    $this->get('/')->assertRedirect(route('login'));
    $this->get(route('users.index'))->assertRedirect(route('login'));
});

it('connecte un utilisateur valide et trace la connexion', function () {
    $this->post('/login', ['email' => 'BOSS@example.test', 'password' => 'Secret123456'])
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($this->org['manager']);
    expect(AuditLog::withoutGlobalScopes()->where('action', 'auth.login')->count())->toBe(1);
});

it('refuse un mauvais mot de passe et trace l\'échec', function () {
    $this->post('/login', ['email' => 'boss@example.test', 'password' => 'mauvais'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(AuditLog::withoutGlobalScopes()->where('action', 'auth.failed')->count())->toBe(1);
});

it('refuse un compte désactivé', function () {
    $user = userWithRole($this->org['organization'], 'technician', ['is_active' => false]);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('déconnecte un utilisateur désactivé pendant sa session', function () {
    $user = userWithRole($this->org['organization'], 'technician');
    $user->forceFill(['is_active' => false])->saveQuietly();

    $this->actingAs($user)->get('/')->assertRedirect(route('login'));
    $this->assertGuest();
});

it('limite les tentatives de connexion', function () {
    foreach (range(1, 5) as $i) {
        $this->post('/login', ['email' => 'boss@example.test', 'password' => 'mauvais']);
    }

    $this->post('/login', ['email' => 'boss@example.test', 'password' => 'Secret123456'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('envoie un lien de réinitialisation sans révéler l\'existence du compte', function () {
    Notification::fake();

    $this->post(route('password.email'), ['email' => 'boss@example.test'])->assertSessionHas('status');
    $this->post(route('password.email'), ['email' => 'inconnu@example.test'])->assertSessionHas('status');

    Notification::assertSentTo($this->org['manager'], ResetPasswordNotification::class);
    Notification::assertCount(1);
});

it('réinitialise le mot de passe avec un jeton valide', function () {
    $token = Password::broker()->createToken($this->org['manager']);

    $this->post(route('password.store'), [
        'token' => $token, 'email' => 'boss@example.test',
        'password' => 'NouveauMotDePasse1', 'password_confirmation' => 'NouveauMotDePasse1',
    ])->assertRedirect(route('login'));

    $this->post('/login', ['email' => 'boss@example.test', 'password' => 'NouveauMotDePasse1'])->assertRedirect(route('dashboard'));
});

it('refuse un mot de passe trop faible', function () {
    $token = Password::broker()->createToken($this->org['manager']);

    $this->post(route('password.store'), [
        'token' => $token, 'email' => 'boss@example.test', 'password' => 'court', 'password_confirmation' => 'court',
    ])->assertSessionHasErrors('password');
});
