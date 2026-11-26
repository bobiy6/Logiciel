<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationController extends Controller
{
    public function edit(TenantContext $context): Response
    {
        return Inertia::render('Core/Organization/Edit', [
            'organization' => $context->organization()->only(['id', 'name', 'email', 'phone', 'default_country', 'locale', 'timezone']),
        ]);
    }

    public function update(Request $request, TenantContext $context): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'timezone' => ['required', 'timezone'],
        ]);

        $context->organization()->update($data);

        return back()->with('success', 'Organisation mise à jour.');
    }
}
