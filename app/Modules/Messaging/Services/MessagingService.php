<?php

namespace App\Modules\Messaging\Services;

use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Messaging\Jobs\SendSmsMessage;
use App\Modules\Messaging\Models\SmsMessage;
use App\Modules\Messaging\Services\Gateways\LogGateway;
use App\Modules\Messaging\Services\Gateways\SmsGateway;
use App\Modules\Messaging\Services\Gateways\TwilioGateway;
use App\Modules\Messaging\Support\MessagingSettings;
use App\Modules\Workshop\Models\Customer;
use App\Modules\Workshop\Models\Ticket;
use Illuminate\Validation\ValidationException;

/**
 * Envoi de SMS / WhatsApp : contrôle du consentement (accepts_sms), numéro au format international,
 * journal des messages, envoi en file d'attente par le fournisseur configuré.
 */
class MessagingService
{
    public function gateway(): SmsGateway
    {
        $s = MessagingSettings::all();
        if ($s['provider'] === 'twilio' && $s['account_sid'] && MessagingSettings::token()) {
            return new TwilioGateway($s['account_sid'], MessagingSettings::token(), $s['sms_from'], $s['whatsapp_from']);
        }

        return new LogGateway;
    }

    public static function providerName(): string
    {
        $s = MessagingSettings::all();

        return $s['provider'] === 'twilio' && $s['account_sid'] && $s['auth_token'] ? 'twilio' : 'log';
    }

    /** Numéro au format E.164 (+32…, +33…) à partir de l'indicatif du pays du magasin, ou null si invalide. */
    public static function normalize(?string $phone, Store $store): ?string
    {
        $digits = preg_replace('/[^\d+]/', '', (string) $phone);
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '00')) {
            $digits = '+'.substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = '+'.$store->country()->phonePrefix().substr($digits, 1);
        } elseif (! str_starts_with($digits, '+')) {
            $digits = '+'.$store->country()->phonePrefix().$digits;
        }

        return preg_match('/^\+[1-9]\d{7,14}$/', $digits) ? $digits : null;
    }

    public static function render(string $template, array $vars): string
    {
        return trim(strtr($template, collect($vars)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => (string) $v])->all()));
    }

    public static function ticketVars(Ticket $ticket): array
    {
        $ticket->loadMissing(['customer', 'device', 'status']);
        $store = Store::find($ticket->store_id);

        return [
            'prenom' => $ticket->customer?->first_name ?: $ticket->customer?->display_name,
            'appareil' => $ticket->device?->label ?? 'appareil',
            'numero' => $ticket->number,
            'statut' => $ticket->status?->name,
            'magasin' => $store?->name,
            'lien' => app(FeatureManager::class)->enabled('portal') ? route('portal.show', $ticket->public_token) : '',
        ];
    }

    /** Un client peut-il recevoir un SMS (consentement + numéro valide) ? */
    public static function canText(?Customer $customer, Store $store): bool
    {
        return $customer && $customer->accepts_sms && self::normalize($customer->mobile ?: $customer->phone, $store) !== null;
    }

    /**
     * @param  array{ticket?: ?Ticket, user?: ?User, channel?: ?string, to?: ?string}  $options
     */
    public function send(?Customer $customer, Store $store, string $body, string $kind, array $options = []): SmsMessage
    {
        if (! app(FeatureManager::class)->enabled('sms')) {
            throw ValidationException::withMessages(['sms' => 'Les SMS ne sont pas activés (Paramètres › Options).']);
        }
        if ($customer && ! $customer->accepts_sms && $kind !== 'test') {
            throw ValidationException::withMessages(['sms' => 'Ce client n\'a pas accepté d\'être contacté par SMS.']);
        }
        $to = self::normalize($options['to'] ?? ($customer?->mobile ?: $customer?->phone), $store);
        if (! $to) {
            throw ValidationException::withMessages(['sms' => 'Numéro de téléphone mobile manquant ou invalide.']);
        }
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > 640) {
            throw ValidationException::withMessages(['body' => 'Le message doit contenir entre 1 et 640 caractères.']);
        }

        $message = SmsMessage::create([
            'store_id' => $store->id, 'customer_id' => $customer?->id, 'ticket_id' => $options['ticket']?->id ?? null,
            'kind' => $kind, 'channel' => $options['channel'] ?? MessagingSettings::get('channel') ?? 'sms', 'to' => $to, 'body' => $body,
            'status' => 'queued', 'provider' => self::providerName(), 'user_id' => $options['user']?->id ?? null,
        ]);
        SendSmsMessage::dispatch($message->id, $message->organization_id)->afterCommit();

        return $message;
    }

    /** Envoi effectif (dans le job), contexte d'organisation déjà positionné. */
    public function deliver(SmsMessage $message): void
    {
        try {
            $id = $this->gateway()->send($message->to, $message->body, $message->channel);
            $message->forceFill(['status' => 'sent', 'provider_id' => $id, 'sent_at' => now(), 'error' => null])->save();
        } catch (\Throwable $e) {
            $message->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 250)])->save();
        }
    }
}
