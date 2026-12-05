<?php

namespace App\Modules\Workshop\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Workshop\Models\TicketStatus;
use App\Modules\Workshop\Support\WorkshopSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WorkshopSettingsController extends Controller
{
    public function edit(): Response
    {
        TicketStatus::ensureDefaults();

        return Inertia::render('Workshop/Settings/Edit', [
            'settings' => WorkshopSettings::all(),
            'statuses' => TicketStatus::query()->orderBy('position')->withCount('tickets')->get(),
            'colors' => TicketStatus::COLORS,
        ]);
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'warranty_days' => ['required', 'integer', 'min:0', 'max:1095'],
            'reminder_days' => ['present', 'array', 'max:5'],
            'reminder_days.*' => ['integer', 'min:1', 'max:365'],
            'abandon_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'default_due_days' => ['required', 'integer', 'min:0', 'max:60'],
            'intake_terms' => ['nullable', 'string', 'max:5000'],
        ]);
        $data['reminder_days'] = collect($data['reminder_days'])->unique()->sort()->values()->all();

        WorkshopSettings::save($data);
        $audit->log('workshop.settings_updated', null, null, $data);

        return back()->with('success', 'Réglages de l\'atelier enregistrés.');
    }

    public function storeStatus(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $data['position'] = (int) TicketStatus::query()->max('position') + 1;
        DB::transaction(fn () => $this->applyDefault(TicketStatus::create($data)));

        return back()->with('success', 'Statut ajouté.');
    }

    public function updateStatus(Request $request, TicketStatus $status): RedirectResponse
    {
        $data = $this->validated($request, $status);
        DB::transaction(function () use ($status, $data) {
            if (isset($data['move'])) {
                $this->move($status, $data['move']);
                unset($data['move']);
            }
            $status->update($data);
            $this->applyDefault($status);
        });

        return back()->with('success', 'Statut mis à jour.');
    }

    public function destroyStatus(TicketStatus $status): RedirectResponse
    {
        if ($status->tickets()->withTrashed()->exists()) {
            throw ValidationException::withMessages(['status' => 'Ce statut est utilisé par des tickets : il ne peut pas être supprimé.']);
        }
        if ($status->is_default) {
            throw ValidationException::withMessages(['status' => 'Le statut par défaut ne peut pas être supprimé.']);
        }
        $status->delete();

        return back()->with('success', 'Statut supprimé.');
    }

    private function validated(Request $request, ?TicketStatus $status = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'color' => ['required', Rule::in(TicketStatus::COLORS)],
            'is_default' => ['boolean'],
            'is_ready' => ['boolean'],
            'is_closed' => ['boolean'],
            'notify_customer' => ['boolean'],
            'customer_message' => ['nullable', 'string', 'max:2000'],
            'notify_sms' => ['boolean'],
            'sms_message' => ['nullable', 'string', 'max:320'],
            'move' => ['nullable', Rule::in(['up', 'down'])],
        ]);
    }

    private function applyDefault(TicketStatus $status): void
    {
        if ($status->is_default) {
            TicketStatus::query()->whereKeyNot($status->id)->where('is_default', true)->update(['is_default' => false]);
        } elseif (! TicketStatus::query()->where('is_default', true)->exists()) {
            $status->update(['is_default' => true]);
        }
    }

    private function move(TicketStatus $status, string $direction): void
    {
        $ordered = TicketStatus::query()->orderBy('position')->get()->values();
        $index = $ordered->search(fn ($s) => $s->id === $status->id);
        $swap = $direction === 'up' ? $index - 1 : $index + 1;
        if ($swap < 0 || $swap >= $ordered->count()) {
            return;
        }
        $items = $ordered->all();
        [$items[$index], $items[$swap]] = [$items[$swap], $items[$index]];
        foreach ($items as $i => $s) {
            TicketStatus::query()->whereKey($s->id)->update(['position' => $i + 1]);
        }
        $status->position = $swap + 1;
    }
}
