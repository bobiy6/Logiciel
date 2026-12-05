<?php

namespace App\Modules\Sales\Console;

use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\Organization;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Quote;
use App\Modules\Sales\Services\CustomerMailer;
use App\Modules\Sales\Support\SalesSettings;
use Illuminate\Console\Command;

/**
 * Chaque jour : relance des devis sans réponse, expiration des devis dépassés,
 * rappels de paiement des factures échues (paliers réglables, par défaut 7, 21 et 45 jours).
 */
class SendSalesRemindersCommand extends Command
{
    protected $signature = 'sales:send-reminders';

    protected $description = 'Relance les devis sans réponse et les factures impayées';

    public function handle(TenantContext $context, AuditLogger $audit): int
    {
        $count = ['quotes' => 0, 'expired' => 0, 'invoices' => 0];
        $organizations = $context->withoutTenant(fn () => Organization::query()->where('is_active', true)->get());

        foreach ($organizations as $organization) {
            $context->run($organization, function () use (&$count, $audit) {
                app(FeatureManager::class)->flush();
                $settings = SalesSettings::all();
                $online = app(FeatureManager::class)->enabled('quotes');

                // Devis expirés.
                Quote::where('status', 'sent')->whereDate('valid_until', '<', now()->toDateString())->each(function (Quote $q) use (&$count) {
                    $q->forceFill(['status' => 'expired'])->save();
                    $count['expired']++;
                });

                // Relance unique des devis sans réponse.
                if ((int) $settings['quote_reminder_days'] > 0) {
                    Quote::where('status', 'sent')->whereNull('reminded_at')
                        ->where('sent_at', '<=', now()->subDays((int) $settings['quote_reminder_days']))
                        ->with(['customer', 'store'])
                        ->each(function (Quote $q) use (&$count, $online) {
                            $sent = CustomerMailer::send($q->customer, $q->store, [
                                'subject' => "Rappel : votre devis {$q->number}",
                                'lines' => array_values(array_filter([
                                    "Nous n'avons pas encore reçu votre réponse à notre devis {$q->number} (".number_format((float) $q->total_gross, 2, ',', ' ').' € TVAC).',
                                    $q->valid_until ? 'Il reste valable jusqu\'au '.$q->valid_until->format('d/m/Y').'.' : null,
                                ])),
                                'action_label' => $online ? 'Voir le devis' : null,
                                'action_url' => $online ? route('portal.quote', $q->public_token) : null,
                            ]);
                            $q->forceFill(['reminded_at' => now()])->saveQuietly();
                            $count['quotes'] += (int) $sent;
                        });
                }

                // Rappels de paiement.
                $stages = collect($settings['invoice_reminder_days'])->map(fn ($d) => (int) $d)->filter()->sort()->values();
                Invoice::unpaid()->whereNotNull('due_date')->whereDate('due_date', '<', now()->toDateString())
                    ->with(['customer', 'store'])
                    ->each(function (Invoice $invoice) use ($stages, &$count, $audit) {
                        $days = (int) $invoice->due_date->startOfDay()->diffInDays(now()->startOfDay());
                        $stage = $stages->filter(fn ($d) => $days >= $d)->count();
                        if ($stage === 0 || $stage <= $invoice->reminder_count) {
                            return;
                        }
                        $sent = CustomerMailer::send($invoice->customer, $invoice->store, [
                            'subject' => ($stage > 1 ? "{$stage}e rappel" : 'Rappel')." : facture {$invoice->number} impayée",
                            'lines' => array_values(array_filter([
                                "Sauf erreur de notre part, la facture {$invoice->number} du ".$invoice->issue_date->format('d/m/Y').' est échue depuis le '.$invoice->due_date->format('d/m/Y').'.',
                                'Montant restant dû : '.number_format((float) $invoice->balance(), 2, ',', ' ').' €.',
                                $invoice->payment_reference ? "Communication pour le virement : {$invoice->payment_reference}" : null,
                                'Si vous avez effectué le paiement entre-temps, merci de ne pas tenir compte de ce message.',
                            ])),
                        ]);
                        $invoice->forceFill(['reminder_count' => $stage, 'last_reminder_at' => now()])->saveQuietly();
                        $audit->log('invoices.reminder_sent', $invoice, null, ['stage' => $stage, 'emailed' => $sent]);
                        $count['invoices']++;
                    });
            });
        }

        $this->info("Devis relancés : {$count['quotes']}, devis expirés : {$count['expired']}, rappels de paiement : {$count['invoices']}.");

        return self::SUCCESS;
    }
}
