<?php

namespace App\Modules\Appointments\Services;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Support\AppointmentSettings;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Messaging\Services\MessagingService;
use App\Modules\Sales\Notifications\CustomerDocumentMessage;
use App\Modules\Workshop\Models\Customer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Créneaux et réservations : plages d'ouverture par jour, durée et capacité d'un créneau,
 * délai minimum, horizon de réservation. Les heures sont calculées dans le fuseau du magasin
 * et stockées en UTC.
 */
class AppointmentService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return list<array{start: string, time: string, available: bool}> */
    public function slots(Store $store, string $date): array
    {
        $s = AppointmentSettings::for($store);
        $tz = $store->timezone ?: 'Europe/Brussels';
        $day = Carbon::parse($date, $tz)->startOfDay();
        $earliest = now($tz)->addHours((int) $s['min_notice_hours']);
        $latest = now($tz)->startOfDay()->addDays((int) $s['max_days_ahead'])->endOfDay();
        if ($day->gt($latest) || $day->lt(now($tz)->startOfDay())) {
            return [];
        }
        $taken = Appointment::where('store_id', $store->id)->where('status', 'confirmed')
            ->whereBetween('starts_at', [$day->copy()->utc(), $day->copy()->endOfDay()->utc()])->get(['starts_at', 'ends_at']);

        $slots = [];
        foreach ($s['hours'][$day->dayOfWeekIso] ?? $s['hours'][(string) $day->dayOfWeekIso] ?? [] as [$open, $close]) {
            $cursor = $day->copy()->setTimeFromTimeString($open);
            $end = $day->copy()->setTimeFromTimeString($close);
            while ($cursor->copy()->addMinutes((int) $s['slot_minutes'])->lte($end)) {
                $slotEnd = $cursor->copy()->addMinutes((int) $s['slot_minutes']);
                $count = $taken->filter(fn ($a) => $a->starts_at->lt($slotEnd->copy()->utc()) && $a->ends_at->gt($cursor->copy()->utc()))->count();
                $slots[] = ['start' => $cursor->copy()->utc()->toIso8601String(), 'time' => $cursor->format('H:i'), 'available' => $cursor->gte($earliest) && $count < (int) $s['capacity']];
                $cursor = $slotEnd;
            }
        }

        return $slots;
    }

    /** Jours réservables avec le nombre de créneaux libres. */
    public function days(Store $store): Collection
    {
        $s = AppointmentSettings::for($store);
        $tz = $store->timezone ?: 'Europe/Brussels';

        return collect(range(0, (int) $s['max_days_ahead']))->map(function ($i) use ($store, $tz) {
            $date = now($tz)->startOfDay()->addDays($i);

            return ['date' => $date->toDateString(), 'free' => collect($this->slots($store, $date->toDateString()))->where('available', true)->count()];
        })->filter(fn ($d) => $d['free'] > 0)->values();
    }

    /**
     * @param  array{name: string, email?: ?string, phone?: ?string, reason: string, device?: ?string, message?: ?string, starts_at: string, accepts_sms?: bool, customer_id?: ?int, internal_notes?: ?string}  $data
     */
    public function book(Store $store, array $data, string $source = 'online', ?User $user = null): Appointment
    {
        $settings = AppointmentSettings::for($store);
        $start = Carbon::parse($data['starts_at'])->utc();
        $duration = (int) $settings['slot_minutes'];

        $appointment = DB::transaction(function () use ($store, $data, $source, $user, $start, $duration) {
            DB::select('SELECT pg_advisory_xact_lock(?, ?)', [4242, $store->id]); // réservations d'un magasin sérialisées
            if ($source === 'online') {
                $tz = $store->timezone ?: 'Europe/Brussels';
                $slot = collect($this->slots($store, $start->copy()->setTimezone($tz)->toDateString()))->firstWhere('start', $start->toIso8601String());
                if (! $slot || ! $slot['available']) {
                    throw ValidationException::withMessages(['starts_at' => 'Ce créneau n\'est plus disponible. Choisissez-en un autre.']);
                }
            }
            $customer = ! empty($data['customer_id']) ? Customer::find($data['customer_id'])
                : (! empty($data['email']) ? Customer::whereRaw('lower(email) = ?', [mb_strtolower($data['email'])])->first() : null);

            $appointment = new Appointment([
                'store_id' => $store->id, 'customer_id' => $customer?->id, 'name' => $data['name'] ?? $customer?->display_name,
                'email' => $data['email'] ?? $customer?->email, 'phone' => $data['phone'] ?? ($customer?->mobile ?: $customer?->phone),
                'accepts_sms' => (bool) ($data['accepts_sms'] ?? $customer?->accepts_sms ?? false), 'reason' => $data['reason'],
                'device' => $data['device'] ?? null, 'message' => $data['message'] ?? null, 'internal_notes' => $data['internal_notes'] ?? null,
                'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes($duration),
            ]);
            $appointment->forceFill(['source' => $source, 'status' => 'confirmed', 'public_token' => Str::random(48), 'created_by' => $user?->id])->save();

            return $appointment;
        });

        $this->confirm($appointment, $store);

        return $appointment;
    }

    public function cancel(Appointment $appointment, bool $byCustomer = false): Appointment
    {
        if ($appointment->status !== 'confirmed') {
            throw ValidationException::withMessages(['appointment' => 'Ce rendez-vous n\'est plus actif.']);
        }
        $appointment->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();
        if ($byCustomer) {
            $this->audit->log('appointments.cancelled_by_customer', $appointment);
        }

        return $appointment;
    }

    public function setStatus(Appointment $appointment, string $status): Appointment
    {
        if (! isset(Appointment::STATUSES[$status])) {
            throw ValidationException::withMessages(['status' => 'Statut inconnu.']);
        }
        $appointment->forceFill(['status' => $status, 'cancelled_at' => $status === 'cancelled' ? now() : null])->save();

        return $appointment;
    }

    /** E-mail de confirmation avec lien d'annulation. */
    public function confirm(Appointment $a, Store $store): void
    {
        if (! $a->email) {
            return;
        }
        $when = $a->starts_at->copy()->setTimezone($store->timezone ?: 'Europe/Brussels');
        Notification::route('mail', [$a->email => $a->name])->notify(new CustomerDocumentMessage([
            'subject' => "Rendez-vous confirmé — {$store->name}",
            'greeting' => "Bonjour {$a->name},",
            'lines' => array_values(array_filter([
                'Votre rendez-vous est confirmé le '.$when->translatedFormat('l j F Y').' à '.$when->format('H:i').'.',
                "Motif : {$a->reason}".($a->device ? " ({$a->device})" : ''),
                "Adresse : {$store->street}, {$store->postal_code} {$store->city}",
                'Un empêchement ? Annulez en un clic avec le bouton ci-dessous.',
            ])),
            'action_label' => 'Voir ou annuler mon rendez-vous', 'action_url' => route('booking.appointment', $a->public_token),
            'attachment_path' => null, 'attachment_name' => null,
            'store_name' => $store->name, 'store_phone' => $store->phone, 'store_email' => $store->email,
        ]));
    }

    /** Rappel la veille (e-mail, et SMS si accepté et activé). */
    public function remind(Appointment $a, Store $store): void
    {
        $when = $a->starts_at->copy()->setTimezone($store->timezone ?: 'Europe/Brussels');
        $text = "Rappel : rendez-vous chez {$store->name} le ".$when->translatedFormat('l j F').' à '.$when->format('H:i').'.';
        if ($a->email) {
            Notification::route('mail', [$a->email => $a->name])->notify(new CustomerDocumentMessage([
                'subject' => "Rappel de votre rendez-vous — {$store->name}", 'greeting' => "Bonjour {$a->name},",
                'lines' => [$text, "Adresse : {$store->street}, {$store->postal_code} {$store->city}"],
                'action_label' => 'Voir ou annuler', 'action_url' => route('booking.appointment', $a->public_token),
                'attachment_path' => null, 'attachment_name' => null, 'store_name' => $store->name, 'store_phone' => $store->phone, 'store_email' => $store->email,
            ]));
        }
        if ($a->accepts_sms && $a->phone && app(FeatureManager::class)->enabled('sms')) {
            try {
                app(MessagingService::class)->send($a->customer?->accepts_sms ? $a->customer : null, $store, $text.' Annulation : '.route('booking.appointment', $a->public_token), 'appointment', ['to' => $a->phone]);
            } catch (\Throwable $e) {
                Log::warning('Rappel SMS non envoyé : '.$e->getMessage());
            }
        }
        $a->forceFill(['reminder_sent_at' => now()])->saveQuietly();
    }
}
