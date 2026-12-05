<?php

namespace App\Modules\Messaging\Services\Gateways;

use Illuminate\Support\Facades\Log;

/** Aucun envoi réel : le message est écrit dans le journal de l'application (tests, démonstration). */
class LogGateway implements SmsGateway
{
    public function send(string $to, string $body, string $channel): ?string
    {
        Log::info("[{$channel}] → {$to} : {$body}");

        return 'log-'.bin2hex(random_bytes(6));
    }
}
