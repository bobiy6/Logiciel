<?php

namespace App\Modules\Messaging\Services\Gateways;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Twilio (SMS et WhatsApp) — identifiants saisis par le manager, jeton chiffré en base. */
class TwilioGateway implements SmsGateway
{
    public function __construct(private readonly string $sid, private readonly string $token, private readonly ?string $smsFrom, private readonly ?string $whatsappFrom) {}

    public function send(string $to, string $body, string $channel): ?string
    {
        $from = $channel === 'whatsapp' ? $this->whatsappFrom : $this->smsFrom;
        if (! $from) {
            throw new RuntimeException('Expéditeur '.($channel === 'whatsapp' ? 'WhatsApp' : 'SMS').' non configuré.');
        }
        $prefix = $channel === 'whatsapp' ? 'whatsapp:' : '';
        $response = Http::asForm()->withBasicAuth($this->sid, $this->token)->timeout(15)
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$this->sid}/Messages.json", [
                'To' => $prefix.$to, 'From' => $prefix.$from, 'Body' => $body,
            ]);
        if ($response->failed()) {
            throw new RuntimeException('Twilio : '.($response->json('message') ?? 'erreur HTTP '.$response->status()));
        }

        return $response->json('sid');
    }
}
