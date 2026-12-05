<?php

namespace App\Modules\Loyalty\Console;

use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Loyalty\Models\PointTransaction;
use App\Modules\Workshop\Models\Customer;
use Illuminate\Console\Command;

/** Vérifie que chaque solde de points correspond à la somme de son journal, mouvement par mouvement. */
class VerifyPointsCommand extends Command
{
    protected $signature = 'points:verify';

    protected $description = 'Vérifie les soldes de points par rapport au journal des mouvements';

    public function handle(TenantContext $context): int
    {
        $errors = $context->withoutTenant(function () {
            $errors = [];
            $running = [];
            PointTransaction::query()->orderBy('id')->each(function (PointTransaction $t) use (&$running, &$errors) {
                $running[$t->customer_id] = round(($running[$t->customer_id] ?? 0) + (float) $t->points, 2);
                if (abs($running[$t->customer_id] - (float) $t->balance_after) > 0.001) {
                    $errors[] = "Mouvement #{$t->id} : solde attendu {$running[$t->customer_id]}, trouvé {$t->balance_after}.";
                }
            });
            Customer::withTrashed()->where(fn ($q) => $q->where('points_balance', '!=', 0)->orWhereIn('id', array_keys($running)))->each(function (Customer $c) use ($running, &$errors) {
                if (abs(($running[$c->id] ?? 0) - (float) $c->points_balance) > 0.001) {
                    $errors[] = "Client #{$c->id} : solde {$c->points_balance}, journal ".($running[$c->id] ?? 0).'.';
                }
            });

            return $errors;
        });

        foreach ($errors as $e) {
            $this->error($e);
        }
        if (! $errors) {
            $this->info('Tous les soldes de points correspondent au journal.');
        }

        return $errors ? self::FAILURE : self::SUCCESS;
    }
}
