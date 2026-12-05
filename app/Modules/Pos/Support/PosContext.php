<?php

namespace App\Modules\Pos\Support;

use App\Modules\Pos\Models\Register;
use App\Modules\Pos\Models\RegisterSession;
use Illuminate\Http\Request;

/** Caisse choisie par l'utilisateur (mémorisée en session HTTP), dans le magasin courant. */
class PosContext
{
    public static function register(Request $request): ?Register
    {
        $registers = Register::forCurrentStore()->where('is_active', true)->orderBy('name')->get();
        $id = (int) $request->session()->get('pos.register_id');

        if ($chosen = $registers->firstWhere('id', $id)) {
            return $chosen;
        }
        // Sans choix mémorisé : la première caisse ouverte, sinon la première par ordre alphabétique.
        $open = RegisterSession::whereIn('register_id', $registers->pluck('id'))->where('status', 'open')->orderBy('id')->value('register_id');

        return $registers->firstWhere('id', $open) ?? $registers->first();
    }

    public static function session(?Register $register): ?RegisterSession
    {
        return $register ? RegisterSession::where('register_id', $register->id)->where('status', 'open')->first() : null;
    }
}
