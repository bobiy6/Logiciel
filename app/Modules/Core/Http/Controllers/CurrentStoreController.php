<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CurrentStoreController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate(['store_id' => ['required', 'integer']]);
        $user = $request->user();

        abort_unless($user->canAccessStore((int) $data['store_id']), 403);

        $user->forceFill(['current_store_id' => $data['store_id']])->saveQuietly();

        return back()->with('success', 'Magasin actif modifié.');
    }
}
