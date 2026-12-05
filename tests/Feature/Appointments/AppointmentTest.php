<?php

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Services\AppointmentService;
use App\Modules\Appointments\Support\AppointmentSettings;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Sales\Notifications\CustomerDocumentMessage;
use App\Modules\Workshop\Models\Customer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;

require_once __DIR__.'/../Workshop/helpers.php';

beforeEach(function () {
    Notification::fake();
    Carbon::setTestNow(Carbon::parse('2026-12-07 08:00:00', 'Europe/Brussels')); // un lundi
    $this->org = provisionOrganization('Alpha');
    $this->key = inTenant($this->org['organization'], function () {
        app(FeatureManager::class)->set('appointments', true);

        return AppointmentSettings::for($this->org['store'])['public_key'];
    });
});

afterEach(fn () => Carbon::setTestNow());

function slotsFor(array $org, string $date): array
{
    return inTenant($org['organization'], fn () => app(AppointmentService::class)->slots($org['store'], $date));
}

function bookOnline($test, string $start, array $data = [])
{
    return $test->post(route('booking.store', $test->key), $data + [
        'starts_at' => $start, 'reason' => 'Diagnostic / devis', 'name' => 'Julie Martin', 'email' => 'julie@example.test', 'phone' => '0470 11 22 33',
    ]);
}

it('calcule les créneaux selon les horaires, le délai minimum et l\'horizon', function () {
    $monday = slotsFor($this->org, '2026-12-07');
    expect($monday)->toHaveCount(15)
        ->and(collect($monday)->firstWhere('time', '09:30')['available'])->toBeFalse() // moins de 2 h
        ->and(collect($monday)->firstWhere('time', '10:00')['available'])->toBeTrue();
    expect(slotsFor($this->org, '2026-12-13'))->toBe([]) // dimanche fermé
        ->and(slotsFor($this->org, '2027-03-01'))->toBe([]) // au-delà de 30 jours
        ->and(slotsFor($this->org, '2026-12-01'))->toBe([]);
});

it('réserve en ligne, rattache le client existant et envoie la confirmation', function () {
    $ticket = makeTicket($this->org);
    $customer = inTenant($this->org['organization'], fn () => tap(Customer::findOrFail($ticket->customer_id))->update(['email' => 'Julie@Example.test']));
    $this->get(route('booking.show', $this->key))->assertOk()->assertInertia(fn ($p) => $p->component('Portal/Booking')->where('bookingKey', $this->key));

    bookOnline($this, '2026-12-08T09:30:00+00:00')->assertSessionHasNoErrors()->assertRedirect();

    inTenant($this->org['organization'], function () use ($customer) {
        $a = Appointment::firstOrFail();
        expect($a->customer_id)->toBe($customer->id)->and($a->source)->toBe('online')->and($a->status)->toBe('confirmed')
            ->and($a->ends_at->diffInMinutes($a->starts_at, true))->toEqual(30);
    });
    Notification::assertSentOnDemand(CustomerDocumentMessage::class);
});

it('refuse un créneau complet, trop proche ou hors horaires', function () {
    bookOnline($this, '2026-12-08T09:30:00+00:00')->assertSessionHasNoErrors();
    bookOnline($this, '2026-12-08T09:30:00+00:00', ['email' => 'autre@example.test'])->assertSessionHasErrors('starts_at');
    bookOnline($this, '2026-12-07T08:30:00+00:00')->assertSessionHasErrors('starts_at'); // 09:30 Bruxelles, préavis < 2 h
    bookOnline($this, '2026-12-08T05:00:00+00:00')->assertSessionHasErrors('starts_at'); // 06:00, fermé
    bookOnline($this, '2026-12-09T09:30:00+00:00', ['website' => 'http://spam'])->assertSessionHasErrors('website');

    inTenant($this->org['organization'], function () {
        expect(Appointment::count())->toBe(1);
        AppointmentSettings::save($this->org['store'], ['capacity' => 2]);
    });
    bookOnline($this, '2026-12-08T09:30:00+00:00', ['email' => 'autre@example.test'])->assertSessionHasNoErrors();
});

it('laisse le client annuler par son lien, avec trace d\'audit, et libère le créneau', function () {
    bookOnline($this, '2026-12-08T09:30:00+00:00');
    $a = inTenant($this->org['organization'], fn () => Appointment::firstOrFail());

    $this->get(route('booking.appointment', $a->public_token))->assertOk()->assertInertia(fn ($p) => $p->component('Portal/Appointment')->missing('appointment.internal_notes'));
    $this->post(route('booking.cancel', $a->public_token))->assertRedirect();
    $this->post(route('booking.cancel', $a->public_token))->assertStatus(422);

    inTenant($this->org['organization'], function () use ($a) {
        expect($a->fresh()->status)->toBe('cancelled')
            ->and(AuditLog::where('action', 'appointments.cancelled_by_customer')->count())->toBe(1);
    });
    expect(collect(slotsFor($this->org, '2026-12-08'))->firstWhere('time', '10:30')['available'])->toBeTrue();
    $this->get(route('booking.appointment', 'inconnu'))->assertNotFound();
});

it('ferme la réservation en ligne si l\'option ou les réglages sont désactivés', function () {
    inTenant($this->org['organization'], fn () => AppointmentSettings::save($this->org['store'], ['enabled' => false]));
    $this->get(route('booking.show', $this->key))->assertNotFound();
    inTenant($this->org['organization'], function () {
        AppointmentSettings::save($this->org['store'], ['enabled' => true]);
        app(FeatureManager::class)->set('appointments', false);
    });
    $this->get(route('booking.show', $this->key))->assertNotFound();
    $this->get(route('booking.show', 'cle-inconnue'))->assertNotFound();
});

it('envoie les rappels la veille, une seule fois', function () {
    bookOnline($this, '2026-12-08T13:00:00+00:00');
    Carbon::setTestNow(Carbon::parse('2026-12-07 16:00:00', 'Europe/Brussels'));
    Artisan::call('appointments:remind');
    Artisan::call('appointments:remind');

    inTenant($this->org['organization'], fn () => expect(Appointment::firstOrFail()->reminder_sent_at)->not->toBeNull());
    Notification::assertSentOnDemandTimes(CustomerDocumentMessage::class, 2); // confirmation + 1 rappel
});

it('ajoute un rendez-vous en interne et le convertit en ticket avec une fiche client', function () {
    $this->actingAs($this->org['manager'])->post(route('appointments.store'), [
        'name' => 'Paul Dubois', 'phone' => '0470 99 88 77', 'email' => 'paul@example.test', 'date' => '2026-12-07', 'time' => '08:00', 'reason' => 'Conseil ou achat', 'device' => 'MacBook Air',
    ])->assertSessionHasNoErrors(); // l'équipe peut placer hors créneau
    $a = inTenant($this->org['organization'], fn () => Appointment::firstOrFail());
    expect($a->source)->toBe('staff');

    $this->actingAs($this->org['manager'])->get(route('appointments.index'))->assertOk()->assertInertia(fn ($p) => $p->component('Appointments/Index')->has('appointments', 1));
    $response = $this->actingAs($this->org['manager'])->post(route('appointments.convert', $a));
    inTenant($this->org['organization'], function () use ($a, $response) {
        $customer = Customer::where('email', 'paul@example.test')->firstOrFail();
        expect($customer->first_name)->toBe('Paul')->and($a->fresh()->status)->toBe('done');
        $response->assertRedirect(route('tickets.create', ['customer' => $customer->id, 'problem' => 'Conseil ou achat — MacBook Air']));
    });
});

it('cloisonne les rendez-vous par organisation et applique les droits', function () {
    bookOnline($this, '2026-12-08T09:30:00+00:00');
    $a = inTenant($this->org['organization'], fn () => Appointment::firstOrFail());
    $other = provisionOrganization('Beta', 'BE', 'b@example.test');
    inTenant($other['organization'], function () {
        app(FeatureManager::class)->set('appointments', true);
        expect(Appointment::count())->toBe(0);
    });
    $this->actingAs($other['manager'])->put(route('appointments.update', $a), ['status' => 'done'])->assertNotFound();

    $tech = userWithRole($this->org['organization'], 'technician');
    $this->actingAs($tech)->get(route('appointments.index'))->assertOk();
    $this->actingAs($tech)->post(route('appointments.store'), ['name' => 'X', 'date' => '2026-12-08', 'time' => '10:00', 'reason' => 'Test'])->assertForbidden();
    $this->actingAs($tech)->put(route('appointments.settings'), [])->assertForbidden();
});
