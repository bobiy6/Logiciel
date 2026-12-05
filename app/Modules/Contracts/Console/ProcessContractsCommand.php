<?php

namespace App\Modules\Contracts\Console;

use App\Modules\Contracts\Models\Contract;
use App\Modules\Contracts\Services\ContractService;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\Organization;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Sales\Services\CustomerMailer;
use Illuminate\Console\Command;

/**
 * Chaque jour : e-mail « Contrat bientôt expiré » (une fois par période), reconduction
 * automatique des contrats échus (avec facture brouillon de la nouvelle période), expiration des autres.
 */
class ProcessContractsCommand extends Command
{
    protected $signature = 'contracts:process';

    protected $description = 'Alertes d\'expiration, reconduction et expiration des contrats';

    public function handle(TenantContext $context, ContractService $contracts, AuditLogger $audit): int
    {
        $count = ['alerts' => 0, 'renewed' => 0, 'expired' => 0];
        $organizations = $context->withoutTenant(fn () => Organization::query()->where('is_active', true)->get());

        foreach ($organizations as $organization) {
            $context->run($organization, function () use (&$count, $contracts, $audit) {
                app(FeatureManager::class)->flush();
                if (! app(FeatureManager::class)->enabled('contracts')) {
                    return;
                }
                $portal = app(FeatureManager::class)->enabled('portal');
                $today = now()->toDateString();

                // Fin de période.
                Contract::where('status', 'active')->whereDate('ends_on', '<', $today)->with(['store', 'customer', 'creator'])->each(function (Contract $c) use (&$count, $contracts, $audit) {
                    if ($c->auto_renew) {
                        $next = $contracts->renew($c);
                        if ((float) $next->price > 0) {
                            $contracts->invoice($next, $next->creator ?? $c->creator);
                        }
                        $count['renewed']++;
                    } else {
                        $c->forceFill(['status' => 'expired'])->save();
                        $audit->log('contracts.expired', $c);
                        $count['expired']++;
                    }
                });

                // Alerte avant échéance.
                Contract::where('status', 'active')->whereNull('expiry_alert_sent_at')->with(['store', 'customer'])->get()
                    ->filter(fn (Contract $c) => $c->daysLeft() <= $c->notice_days)
                    ->each(function (Contract $c) use (&$count, $portal) {
                        $sent = CustomerMailer::send($c->customer, $c->store, [
                            'subject' => "Contrat bientôt expiré — {$c->number}",
                            'lines' => array_values(array_filter([
                                "Votre contrat « {$c->title} » ({$c->number}) arrive à échéance le ".$c->ends_on->format('d/m/Y').'.',
                                $c->auto_renew
                                    ? 'Il sera reconduit automatiquement pour '.$c->duration_months.' mois'.((float) $c->price > 0 ? ' au prix de '.number_format((float) $c->price, 2, ',', ' ').' € TVAC' : '').'. Contactez-nous si vous souhaitez y mettre fin.'
                                    : 'Contactez-nous pour le renouveler et garder votre couverture.',
                                $c->included_minutes !== null ? 'Temps restant sur la période : '.ContractService::hours($c->remainingMinutes()).'.' : null,
                            ])),
                            'action_label' => $portal ? 'Voir mon contrat' : null,
                            'action_url' => $portal ? route('portal.contract', $c->public_token) : null,
                        ]);
                        $c->forceFill(['expiry_alert_sent_at' => now()])->saveQuietly();
                        $count['alerts'] += (int) $sent;
                    });
            });
        }

        $this->info("Alertes : {$count['alerts']} · reconduits : {$count['renewed']} · expirés : {$count['expired']}");

        return self::SUCCESS;
    }
}
