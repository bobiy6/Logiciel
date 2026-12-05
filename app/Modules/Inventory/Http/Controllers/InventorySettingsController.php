<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Inventory\Support\InventorySettings;
use App\Modules\Workshop\Models\TicketStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class InventorySettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('Inventory/Settings/Edit', [
            'settings' => InventorySettings::all(),
            'statuses' => TicketStatus::query()->where('is_closed', false)->orderBy('position')->get(['id', 'name', 'color']),
            'labelFormats' => InventorySettings::LABEL_FORMATS,
            'canUpdate' => $request->user()->can('settings.update'),
        ]);
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'parts_received_status_id' => ['nullable', 'integer', Rule::exists('ticket_statuses', 'id')->where('organization_id', app(TenantContext::class)->organizationId())],
            'label_format' => ['required', Rule::in(array_keys(InventorySettings::LABEL_FORMATS))],
            'label_show_price' => ['boolean'],
            'buyback_terms' => ['required', 'string', 'max:2000'],
        ]);
        $old = InventorySettings::all();
        InventorySettings::save($data);
        $audit->log('settings.inventory_updated', null, $old, InventorySettings::all());

        return back()->with('success', 'Réglages du stock enregistrés.');
    }
}
