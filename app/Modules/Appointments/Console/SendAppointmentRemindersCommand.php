<?php

namespace App\Modules\Appointments\Console;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Appointments\Services\AppointmentService;
use App\Modules\Core\Models\Organization;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Console\Command;

/** Rappel des rendez-vous du lendemain (e-mail, SMS si accepté). */
class SendAppointmentRemindersCommand extends Command
{
    protected $signature = 'appointments:remind';

    protected $description = 'Envoie les rappels des rendez-vous des prochaines 24 heures';

    public function handle(TenantContext $context, AppointmentService $service): int
    {
        $count = 0;
        $organizations = $context->withoutTenant(fn () => Organization::query()->where('is_active', true)->get());
        foreach ($organizations as $organization) {
            $context->run($organization, function () use (&$count, $service) {
                app(FeatureManager::class)->flush();
                if (! app(FeatureManager::class)->enabled('appointments')) {
                    return;
                }
                Appointment::where('status', 'confirmed')->whereNull('reminder_sent_at')
                    ->whereBetween('starts_at', [now()->addHours(2), now()->addHours(24)])->where('created_at', '<', now()->subHours(2))
                    ->each(function (Appointment $a) use (&$count, $service) {
                        $service->remind($a, Store::findOrFail($a->store_id));
                        $count++;
                    });
            });
        }
        $this->info("{$count} rappel(s) envoyé(s).");

        return self::SUCCESS;
    }
}
