<?php

namespace App\Modules\Appointments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Services\AppointmentService;
use App\Modules\Appointments\Support\AppointmentSettings;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Workshop\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Agenda des rendez-vous du magasin. */
class AppointmentController extends Controller
{
    public function index(Request $request, TenantContext $context, AppointmentService $service): Response
    {
        $store = $context->store() ?? abort(409, 'Choisissez un magasin actif.');
        $tz = $store->timezone ?: 'Europe/Brussels';
        $start = Carbon::parse($request->query('week', now($tz)->toDateString()), $tz)->startOfWeek();
        $settings = AppointmentSettings::for($store);

        $items = Appointment::forCurrentStore()->with('customer')->whereBetween('starts_at', [$start->copy()->utc(), $start->copy()->addDays(7)->utc()])->orderBy('starts_at')->get();

        return Inertia::render('Appointments/Index', [
            'week' => $start->toDateString(),
            'days' => collect(range(0, 6))->map(fn ($i) => $start->copy()->addDays($i)->toDateString()),
            'appointments' => $items->map(fn (Appointment $a) => [
                'id' => $a->id, 'name' => $a->name, 'email' => $a->email, 'phone' => $a->phone, 'reason' => $a->reason, 'device' => $a->device,
                'message' => $a->message, 'internal_notes' => $a->internal_notes, 'status' => $a->status, 'source' => $a->source,
                'date' => $a->starts_at->copy()->setTimezone($tz)->toDateString(), 'time' => $a->starts_at->copy()->setTimezone($tz)->format('H:i'),
                'end' => $a->ends_at->copy()->setTimezone($tz)->format('H:i'),
                'customer' => $a->customer ? ['id' => $a->customer->id, 'name' => $a->customer->display_name] : null,
            ]),
            'upcoming' => Appointment::forCurrentStore()->where('status', 'confirmed')->where('starts_at', '>=', now())->count(),
            'today' => Appointment::forCurrentStore()->where('status', 'confirmed')->whereBetween('starts_at', [now($tz)->startOfDay()->utc(), now($tz)->endOfDay()->utc()])->count(),
            'statuses' => Appointment::STATUSES,
            'settings' => $settings,
            'bookingUrl' => route('booking.show', $settings['public_key']),
            'dayNames' => AppointmentSettings::DAYS,
            'timezone' => $tz,
            'canSettings' => $request->user()->can('settings.update'),
        ]);
    }

    public function slots(Request $request, TenantContext $context, AppointmentService $service): JsonResponse
    {
        $date = $request->validate(['date' => ['required', 'date_format:Y-m-d']])['date'];

        return response()->json($service->slots($context->store() ?? abort(409), $date));
    }

    public function store(Request $request, TenantContext $context, AppointmentService $service): RedirectResponse
    {
        $store = $context->store() ?? abort(409, 'Choisissez un magasin actif.');
        $data = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'name' => ['required_without:customer_id', 'nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'reason' => ['required', 'string', 'max:80'],
            'device' => ['nullable', 'string', 'max:120'],
            'internal_notes' => ['nullable', 'string', 'max:1000'],
        ]);
        if (! empty($data['customer_id'])) {
            Customer::findOrFail($data['customer_id']);
        }
        $data['starts_at'] = Carbon::parse($data['date'].' '.$data['time'], $store->timezone ?: 'Europe/Brussels')->utc()->toIso8601String();
        $service->book($store, array_filter($data, fn ($v) => $v !== null && $v !== ''), 'staff', $request->user());

        return back()->with('success', 'Rendez-vous ajouté.');
    }

    public function update(Request $request, Appointment $appointment, AppointmentService $service): RedirectResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(array_keys(Appointment::STATUSES))], 'internal_notes' => ['nullable', 'string', 'max:1000']]);
        if (array_key_exists('internal_notes', $data)) {
            $appointment->forceFill(['internal_notes' => $data['internal_notes']])->save();
        }
        if (! empty($data['status'])) {
            $service->setStatus($appointment, $data['status']);
        }

        return back()->with('success', 'Rendez-vous mis à jour.');
    }

    /** Accueil du client : fiche créée au besoin, puis ouverture d'un ticket. */
    public function convert(Request $request, Appointment $appointment): RedirectResponse
    {
        abort_unless($request->user()->can('tickets.create'), 403);
        $customer = $appointment->customer;
        if (! $customer) {
            $parts = preg_split('/\s+/', trim($appointment->name), 2);
            $customer = Customer::create(['first_name' => $parts[0], 'last_name' => $parts[1] ?? '', 'email' => $appointment->email, 'mobile' => $appointment->phone,
                'accepts_sms' => $appointment->accepts_sms, 'source' => 'Rendez-vous en ligne']);
        }
        $appointment->forceFill(['customer_id' => $customer->id, 'status' => 'done'])->save();

        return redirect()->route('tickets.create', ['customer' => $customer->id, 'problem' => trim($appointment->reason.($appointment->device ? " — {$appointment->device}" : '').($appointment->message ? "\n{$appointment->message}" : ''))]);
    }

    public function updateSettings(Request $request, TenantContext $context, AuditLogger $audit): RedirectResponse
    {
        $store = $context->store() ?? abort(409);
        $data = $request->validate([
            'enabled' => ['boolean'],
            'slot_minutes' => ['required', 'integer', Rule::in([10, 15, 20, 30, 45, 60, 90, 120])],
            'capacity' => ['required', 'integer', 'min:1', 'max:20'],
            'min_notice_hours' => ['required', 'integer', 'min:0', 'max:168'],
            'max_days_ahead' => ['required', 'integer', 'min:1', 'max:120'],
            'hours' => ['required', 'array'],
            'hours.*' => ['array', 'max:4'],
            'hours.*.*' => ['array', 'size:2'],
            'hours.*.*.*' => ['date_format:H:i'],
            'reasons' => ['required', 'array', 'min:1', 'max:12'],
            'reasons.*' => ['required', 'string', 'max:80'],
            'intro' => ['nullable', 'string', 'max:500'],
        ]);
        foreach ($data['hours'] as $day => $ranges) {
            foreach ($ranges as [$open, $close]) {
                abort_if($open >= $close, 422, 'Plage horaire invalide ('.(AppointmentSettings::DAYS[$day] ?? $day).').');
            }
        }
        AppointmentSettings::save($store, $data);
        $audit->log('settings.appointments_updated', $store);

        return back()->with('success', 'Réglages des rendez-vous enregistrés.');
    }
}
