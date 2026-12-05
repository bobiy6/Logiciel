<?php

namespace App\Modules\Messaging\Jobs;

use App\Modules\Core\Models\Organization;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Messaging\Models\SmsMessage;
use App\Modules\Messaging\Services\MessagingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Envoi d'un SMS en file d'attente (identifiants seulement : le job rétablit le contexte d'organisation). */
class SendSmsMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $messageId, public readonly int $organizationId) {}

    public function handle(TenantContext $context, MessagingService $messaging): void
    {
        $organization = $context->withoutTenant(fn () => Organization::find($this->organizationId));
        if (! $organization) {
            return;
        }
        $context->run($organization, function () use ($messaging) {
            $message = SmsMessage::find($this->messageId);
            if ($message && $message->status === 'queued') {
                $messaging->deliver($message);
            }
        });
    }
}
