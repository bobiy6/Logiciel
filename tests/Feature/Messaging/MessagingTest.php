<?php

use App\Modules\Core\Services\FeatureManager;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Messaging\Models\ReviewRequest;
use App\Modules\Messaging\Models\SmsMessage;
use App\Modules\Messaging\Services\MessagingService;
use App\Modules\Messaging\Support\MessagingSettings;
use App\Modules\Workshop\Models\TicketStatus;
use App\Modules\Workshop\Services\TicketService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

require_once __DIR__.'/../Workshop/helpers.php';

beforeEach(function () {
    Notification::fake();
    $this->org = provisionOrganization('Alpha');
    inTenant($this->org['organization'], function () {
        app(FeatureManager::class)->set('sms', true);
        app(FeatureManager::class)->set('reviews', true);
        $this->ready = TicketStatus::where('is_ready', true)->firstOrFail();
        $this->ready->update(['notify_sms' => true, 'sms_message' => 'Bonjour {prenom}, votre {appareil} est prêt. {magasin}']);
    });
    $this->ticket = makeTicket($this->org);
    inTenant($this->org['organization'], fn () => $this->ticket->customer->update(['mobile' => '0470 12 34 56', 'accepts_sms' => true, 'accepts_marketing' => true]));
});

function changeTo(array $org, $ticket, TicketStatus $status)
{
    return inTenant($org['organization'], function () use ($org, $ticket, $status) {
        app(TenantContext::class)->setStore($org['store']);

        return app(TicketService::class)->changeStatus($ticket->fresh(), $status, $org['manager']);
    });
}

it('normalise les numéros au format international selon le pays du magasin', function () {
    $be = $this->org['store'];
    expect(MessagingService::normalize('0470 12 34 56', $be))->toBe('+32470123456')
        ->and(MessagingService::normalize('0032 470 12 34 56', $be))->toBe('+32470123456')
        ->and(MessagingService::normalize('+33 6 12 34 56 78', $be))->toBe('+33612345678')
        ->and(MessagingService::normalize('12', $be))->toBeNull();
    $fr = provisionOrganization('Beta', 'FR')['store'];
    expect(MessagingService::normalize('06 12 34 56 78', $fr))->toBe('+33612345678');
});

it('envoie un SMS quand le ticket passe à un statut prévu, seulement si le client a accepté', function () {
    changeTo($this->org, $this->ticket, $this->ready);
    inTenant($this->org['organization'], function () {
        $sms = SmsMessage::firstOrFail();
        expect($sms->to)->toBe('+32470123456')->and($sms->status)->toBe('sent')->and($sms->kind)->toBe('status')
            ->and($sms->body)->toContain('Bonjour Jean, votre Apple iPhone 12 est prêt.');
    });

    $other = makeTicket($this->org);
    inTenant($this->org['organization'], fn () => $other->customer->update(['mobile' => '0470999999', 'accepts_sms' => false]));
    changeTo($this->org, $other, $this->ready);
    inTenant($this->org['organization'], fn () => expect(SmsMessage::count())->toBe(1));
});

it('envoie par Twilio avec le jeton chiffré, jamais stocké en clair', function () {
    Http::fake(['api.twilio.com/*' => Http::sequence()->push(['sid' => 'SM123'], 201)->push(['message' => 'Numéro invalide'], 400)]);
    $this->actingAs($this->org['manager'])->put(route('messages.settings'), [
        'provider' => 'twilio', 'account_sid' => 'AC0123456789', 'auth_token' => 'super-secret-token', 'sms_from' => 'Atelier', 'whatsapp_from' => '',
        'channel' => 'sms', 'review_delay_hours' => 2, 'review_interval_days' => 180, 'review_message' => 'Merci {prenom} : {lien}', 'review_urls' => [],
    ])->assertSessionHasNoErrors();
    expect(DB::table('settings')->where('key', 'messaging')->value('value'))->not->toContain('super-secret-token');

    changeTo($this->org, $this->ticket, $this->ready);
    inTenant($this->org['organization'], fn () => expect(SmsMessage::firstOrFail()->only('status', 'provider', 'provider_id'))->toBe(['status' => 'sent', 'provider' => 'twilio', 'provider_id' => 'SM123']));
    Http::assertSent(fn ($r) => $r['To'] === '+32470123456' && $r['From'] === 'Atelier' && $r->hasHeader('Authorization', 'Basic '.base64_encode('AC0123456789:super-secret-token')));

    $this->actingAs($this->org['manager'])->post(route('tickets.sms', $this->ticket), ['body' => 'Test'])->assertSessionHasNoErrors();
    inTenant($this->org['organization'], fn () => expect(SmsMessage::latest('id')->first()->only('status', 'error'))->toBe(['status' => 'failed', 'error' => 'Twilio : Numéro invalide']));
});

it('envoie un SMS manuel depuis le ticket avec le bon droit', function () {
    $tech = userWithRole($this->org['organization'], 'technician');
    $this->actingAs($tech)->post(route('tickets.sms', $this->ticket), ['body' => 'Votre pièce est arrivée'])->assertSessionHasNoErrors();
    $this->actingAs(userWithRole($this->org['organization'], 'accounting'))->post(route('tickets.sms', $this->ticket), ['body' => 'x'])->assertForbidden();
    inTenant($this->org['organization'], fn () => expect(SmsMessage::where('kind', 'manual')->count())->toBe(1));
    $this->actingAs($this->org['manager'])->get(route('tickets.show', $this->ticket))->assertOk()->assertInertia(fn ($p) => $p->has('messages.items', 1)->where('messages.canText', true));
    $this->actingAs($this->org['manager'])->get(route('messages.index'))->assertOk();
});

it('programme une demande d\'avis après le retrait et l\'envoie une seule fois par période', function () {
    inTenant($this->org['organization'], fn () => MessagingSettings::save(['review_urls' => [$this->org['store']->id => 'https://g.page/r/demo/review'], 'review_delay_hours' => 2]));
    inTenant($this->org['organization'], function () {
        app(TenantContext::class)->setStore($this->org['store']);
        app(TicketService::class)->pickup($this->ticket->fresh(), null, $this->org['manager']);
    });
    $request = inTenant($this->org['organization'], fn () => ReviewRequest::firstOrFail());
    expect($request->status)->toBe('pending')->and($request->channel)->toBe('sms');

    Artisan::call('reviews:send');
    expect($request->fresh()->status)->toBe('pending');
    Carbon::setTestNow(now()->addHours(3));
    Artisan::call('reviews:send');
    expect($request->fresh()->status)->toBe('sent');
    inTenant($this->org['organization'], fn () => expect(SmsMessage::where('kind', 'review')->firstOrFail()->body)->toContain('https://g.page/r/demo/review'));

    // Deuxième retrait du même client : pas de nouvelle demande avant 180 jours.
    $again = inTenant($this->org['organization'], function () {
        app(TenantContext::class)->setStore($this->org['store']);

        return app(TicketService::class)->create(['customer_id' => $this->ticket->customer_id, 'device_id' => $this->ticket->device_id, 'problem' => 'Batterie', 'unlock_type' => 'none'], $this->org['store'], $this->org['manager']);
    });
    inTenant($this->org['organization'], fn () => app(TicketService::class)->pickup($again->fresh(), null, $this->org['manager']));
    inTenant($this->org['organization'], fn () => expect(ReviewRequest::count())->toBe(1));
    Carbon::setTestNow();
});

it('ne demande pas d\'avis sans consentement marketing', function () {
    inTenant($this->org['organization'], function () {
        MessagingSettings::save(['review_urls' => [$this->org['store']->id => 'https://g.page/r/demo/review']]);
        $this->ticket->customer->update(['accepts_marketing' => false]);
        app(TenantContext::class)->setStore($this->org['store']);
        app(TicketService::class)->pickup($this->ticket->fresh(), null, $this->org['manager']);
        expect(ReviewRequest::count())->toBe(0);
    });
});

it('isole les messages par organisation', function () {
    changeTo($this->org, $this->ticket, $this->ready);
    $other = provisionOrganization('Beta', 'FR');
    inTenant($other['organization'], fn () => expect(SmsMessage::count())->toBe(0)->and(ReviewRequest::count())->toBe(0));
    inTenant($other['organization'], fn () => app(FeatureManager::class)->set('sms', true));
    $this->actingAs($other['manager'])->post(route('tickets.sms', $this->ticket), ['body' => 'x'])->assertNotFound();
});
