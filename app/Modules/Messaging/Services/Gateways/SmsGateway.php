<?php

namespace App\Modules\Messaging\Services\Gateways;

interface SmsGateway
{
    /**
     * Envoie un message et renvoie l'identifiant du fournisseur.
     *
     * @throws \RuntimeException en cas d'échec
     */
    public function send(string $to, string $body, string $channel): ?string;
}
