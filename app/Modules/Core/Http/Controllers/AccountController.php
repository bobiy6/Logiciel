<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Inertia\Inertia;
use Inertia\Response;

/** Paramètres du compte de l'utilisateur connecté (nom, thème, mot de passe). */
class AccountController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Core/Account/Edit', [
            'account' => ['name' => $user->name, 'email' => $user->email, 'theme' => $user->theme ?? 'light'],
            'themes' => User::THEMES,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'theme' => ['required', Rule::in(array_keys(User::THEMES))],
        ]);

        // Le changement de nom est journalisé par le trait Auditable ; le thème est purement visuel.
        $user->fill($data)->save();

        return back()->with('success', 'Vos paramètres ont été enregistrés.');
    }

    public function password(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $user->forceFill(['password' => $request->input('password')])->save(); // haché par le cast « hashed »
        $this->audit->log('account.password_changed', $user);

        return back()->with('success', 'Votre mot de passe a été modifié.');
    }
}
