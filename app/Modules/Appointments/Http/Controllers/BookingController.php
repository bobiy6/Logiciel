<?php

namespace App\Modules\Appointments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Services\AppointmentService;
use App\Modules\Appointments\Support\AppointmentSettings;
use App\Modules\Core\Models\Organization;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Prise de rendez-vous publique (lien du magasin, à intégrer au site ou au portail). */
class BookingController extends Controller
{
    public function show(string $key, AppointmentService $service): Response
    {
        [$store, $settings] = $this->resolve($key);

        return Inertia::render('Portal/Booking', [
            'bookingKey' => $key,
            'store' => $store->only('name', 'street', 'postal_code', 'city', 'phone', 'email', 'website'),
            'reasons' => $settings['reasons'],
            'intro' => $settings['intro'],
            'days' => $service->days($store),
            'timezone' => $store->timezone ?: 'Europe/Brussels',
            'smsEnabled' => app(FeatureManager::class)->enabled('sms'),
        ]);
    }

    public function slots(Request $request, string $key, AppointmentService $service): JsonResponse
    {
        [$store] = $this->resolve($key);
        $date = $request->validate(['date' => ['required', 'date_format:Y-m-d']])['date'];

        return response()->json($service->slots($store, $date));
    }

    public function store(Request $request, string $key, AppointmentService $service): RedirectResponse
    {
        [$store, $settings] = $this->resolve($key);
        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'reason' => ['required', Rule::in($settings['reasons'])],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:40'],
            'device' => ['nullable', 'string', 'max:120'],
            'message' => ['nullable', 'string', 'max:1000'],
            'accepts_sms' => ['boolean'],
            'website' => ['prohibited'], // piège à robots
        ], ['email.required' => 'Indiquez votre adresse e-mail pour recevoir la confirmation.']);
        unset($data['website']);
        $appointment = $service->book($store, $data);

        return redirect()->route('booking.appointment', $appointment->public_token)->with('success', 'Votre rendez-vous est confirmé. Un e-mail de confirmation vous a été envoyé.');
    }

    public function appointment(string $token): Response
    {
        $a = $this->appointmentFor($token);
        $store = Store::findOrFail($a->store_id);

        return Inertia::render('Portal/Appointment', [
            'token' => $token,
            'appointment' => ['name' => $a->name, 'reason' => $a->reason, 'device' => $a->device, 'status' => $a->status, 'status_label' => Appointment::STATUSES[$a->status],
                'starts_at' => $a->starts_at->toIso8601String(), 'cancellable' => $a->isCancellable()],
            'store' => $store->only('name', 'street', 'postal_code', 'city', 'phone', 'email'),
            'timezone' => $store->timezone ?: 'Europe/Brussels',
            'bookingUrl' => route('booking.show', AppointmentSettings::for($store)['public_key']),
        ]);
    }

    public function cancel(string $token, AppointmentService $service): RedirectResponse
    {
        $a = $this->appointmentFor($token);
        abort_unless($a->isCancellable(), 422, 'Ce rendez-vous ne peut plus être annulé en ligne.');
        $service->cancel($a, true);

        return back()->with('success', 'Votre rendez-vous a été annulé.');
    }

    /** @return array{0: Store, 1: array} */
    private function resolve(string $key): array
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{24}$/', $key) === 1, 404);
        $context = app(TenantContext::class);
        $setting = $context->withoutTenant(fn () => Setting::query()->where('key', AppointmentSettings::KEY)->whereNotNull('store_id')->where('value->public_key', $key)->first());
        abort_unless($setting, 404);
        $this->enter($setting->organization_id, $setting->store_id);
        $store = Store::findOrFail($setting->store_id);
        $settings = AppointmentSettings::for($store);
        abort_unless($store->is_active && $settings['enabled'], 404);

        return [$store, $settings];
    }

    private function appointmentFor(string $token): Appointment
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{48}$/', $token) === 1, 404);
        $a = app(TenantContext::class)->withoutTenant(fn () => Appointment::where('public_token', $token)->first());
        abort_unless($a, 404);
        $this->enter($a->organization_id, $a->store_id);

        return Appointment::findOrFail($a->id);
    }

    private function enter(int $organizationId, int $storeId): void
    {
        $context = app(TenantContext::class);
        $organization = $context->withoutTenant(fn () => Organization::find($organizationId));
        abort_unless($organization?->is_active, 404);
        $context->set($organization);
        $context->setStore($storeId);
        app(FeatureManager::class)->flush();
        abort_unless(app(FeatureManager::class)->enabled('appointments'), 404);
    }
}
