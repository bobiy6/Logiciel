<?php

namespace App\Modules\Messaging\Console;

use App\Modules\Core\Models\Organization;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Messaging\Models\ReviewRequest;
use App\Modules\Messaging\Services\MessagingService;
use App\Modules\Messaging\Support\MessagingSettings;
use App\Modules\Sales\Services\CustomerMailer;
use Illuminate\Console\Command;

/** Envoie les demandes d'avis arrivées à échéance (SMS / WhatsApp ou e-mail). */
class SendReviewRequestsCommand extends Command
{
    protected $signature = 'reviews:send';

    protected $description = 'Envoie les demandes d\'avis Google programmées';

    public function handle(TenantContext $context, MessagingService $messaging): int
    {
        $sent = 0;
        $organizations = $context->withoutTenant(fn () => Organization::query()->where('is_active', true)->get());
        foreach ($organizations as $organization) {
            $context->run($organization, function () use (&$sent, $messaging) {
                app(FeatureManager::class)->flush();
                ReviewRequest::where('status', 'pending')->where('send_at', '<=', now())->with(['customer', 'store', 'ticket'])->each(function (ReviewRequest $r) use (&$sent, $messaging) {
                    $url = MessagingSettings::reviewUrl($r->store_id);
                    $customer = $r->customer;
                    if (! $url || ! app(FeatureManager::class)->enabled('reviews') || ! $customer?->accepts_marketing) {
                        $r->forceFill(['status' => 'skipped'])->save();

                        return;
                    }
                    $vars = ['prenom' => $customer->first_name ?: $customer->display_name, 'magasin' => $r->store->name, 'lien' => $url];
                    $ok = false;
                    try {
                        if ($r->channel === 'email') {
                            $ok = CustomerMailer::send($customer, $r->store, [
                                'subject' => "Votre avis sur {$r->store->name}",
                                'lines' => ['Merci de nous avoir confié votre appareil !', 'Si vous êtes satisfait de notre service, un petit avis Google nous aiderait beaucoup. Cela ne prend qu\'une minute.'],
                                'action_label' => 'Laisser un avis', 'action_url' => $url,
                            ]);
                        } else {
                            $messaging->send($customer, $r->store, MessagingService::render(MessagingSettings::get('review_message'), $vars), 'review', ['ticket' => $r->ticket, 'channel' => $r->channel]);
                            $ok = true;
                        }
                    } catch (\Throwable) {
                        $ok = false;
                    }
                    $r->forceFill($ok ? ['status' => 'sent', 'sent_at' => now()] : ['status' => 'skipped'])->save();
                    $sent += (int) $ok;
                });
            });
        }
        $this->info("{$sent} demande(s) d'avis envoyée(s).");

        return self::SUCCESS;
    }
}
