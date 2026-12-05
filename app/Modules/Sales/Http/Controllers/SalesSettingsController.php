<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Countries\CountryRegistry;
use App\Modules\Core\Models\Store;
use App\Modules\Sales\Support\SalesSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SalesSettingsController extends Controller
{
    public function edit(Request $request, CountryRegistry $countries): Response
    {
        $codes = Store::query()->distinct()->pluck('country_code');

        return Inertia::render('Sales/Settings/Edit', [
            'settings' => SalesSettings::all(),
            'accounts' => $codes->mapWithKeys(fn ($code) => [$code => [
                'name' => $countries->get($code)->name(),
                'defaults' => $countries->get($code)->defaultAccounts(),
                'values' => SalesSettings::accounts($countries->get($code)),
            ]]),
            'canUpdate' => $request->user()->can('settings.update'),
        ]);
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'quote_validity_days' => ['required', 'integer', 'min:1', 'max:365'],
            'quote_reminder_days' => ['required', 'integer', 'min:0', 'max:90'],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:120'],
            'payment_terms_days_business' => ['required', 'integer', 'min:0', 'max:120'],
            'invoice_reminder_days' => ['array', 'max:5'],
            'invoice_reminder_days.*' => ['integer', 'min:1', 'max:365'],
            'quote_footer' => ['nullable', 'string', 'max:2000'],
            'invoice_footer' => ['nullable', 'string', 'max:2000'],
            'accounts' => ['array'],
            'accounts.*' => ['array'],
            'accounts.*.*' => ['nullable', 'string', 'max:20'],
        ]);
        $old = SalesSettings::all();
        SalesSettings::save($data);
        $audit->log('settings.sales_updated', null, $old, SalesSettings::all());

        return back()->with('success', 'Réglages des ventes enregistrés.');
    }
}
