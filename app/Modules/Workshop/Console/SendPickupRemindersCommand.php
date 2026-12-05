<?php

namespace App\Modules\Workshop\Console;

use App\Modules\Core\Models\Organization;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Workshop\Models\Ticket;
use App\Modules\Workshop\Services\TicketService;
use App\Modules\Workshop\Support\WorkshopSettings;
use Illuminate\Console\Command;

/**
 * Relance les clients dont l'appareil est prêt mais pas encore récupéré
 * (par défaut après 30, 60 et 90 jours). Lancée chaque jour par le planificateur.
 */
class SendPickupRemindersCommand extends Command
{
    protected $signature = 'tickets:send-reminders';

    protected $description = 'Relance les clients qui n\'ont pas récupéré leur appareil';

    public function handle(TenantContext $context, TicketService $tickets): int
    {
        $total = 0;
        $organizations = $context->withoutTenant(fn () => Organization::query()->where('is_active', true)->get());

        foreach ($organizations as $organization) {
            $total += $context->run($organization, function () use ($tickets) {
                $settings = WorkshopSettings::all();
                $stages = collect($settings['reminder_days'])->map(fn ($d) => (int) $d)->filter()->sort()->values();
                $sent = 0;

                Ticket::query()->open()->whereNull('picked_up_at')->whereNotNull('ready_at')
                    ->whereHas('status', fn ($q) => $q->where('is_ready', true))
                    ->with(['customer', 'device', 'status', 'store'])
                    ->each(function (Ticket $ticket) use ($stages, $settings, $tickets, &$sent) {
                        $days = (int) $ticket->ready_at->diffInDays(now());
                        $stage = $stages->filter(fn ($d) => $days >= $d)->count();
                        if ($stage === 0 || $stage <= $ticket->reminder_stage) {
                            return;
                        }

                        $last = $stage === $stages->count();
                        $message = "Votre appareil vous attend au magasin depuis {$days} jours.\nMerci de venir le récupérer dès que possible.";
                        if ($last && $settings['abandon_days']) {
                            $message .= "\nSans nouvelles de votre part, il pourra être considéré comme abandonné après {$settings['abandon_days']} jours, conformément à nos conditions générales.";
                        }

                        $emailed = $tickets->notifyCustomer($ticket, $message, 'Rappel : votre appareil est prêt');
                        $ticket->notes()->create([
                            'type' => 'system',
                            'body' => "Relance n° {$stage} ({$days} jours)".($emailed ? ' envoyée par e-mail.' : ' : pas d\'e-mail (adresse absente ou refusée), à contacter par téléphone.'),
                            'emailed_at' => $emailed ? now() : null,
                        ]);
                        $ticket->forceFill(['reminder_stage' => $stage, 'last_reminder_at' => now()])->saveQuietly();
                        $sent++;
                    });

                return $sent;
            });
        }

        $this->info("{$total} relance(s) traitée(s).");

        return self::SUCCESS;
    }
}
