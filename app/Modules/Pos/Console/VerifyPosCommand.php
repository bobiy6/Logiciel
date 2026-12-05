<?php

namespace App\Modules\Pos\Console;

use App\Modules\Core\Models\Organization;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Pos\Models\PosSale;
use App\Modules\Pos\Models\RegisterSession;
use App\Modules\Pos\Services\PosService;
use Illuminate\Console\Command;

/** Contrôle d'intégrité de la caisse : numérotation continue, chaînage des tickets et des rapports Z. */
class VerifyPosCommand extends Command
{
    protected $signature = 'pos:verify';

    protected $description = 'Vérifie la numérotation et le chaînage des tickets de caisse et des rapports Z';

    public function handle(TenantContext $context): int
    {
        $errors = [];
        $count = 0;
        $organizations = $context->withoutTenant(fn () => Organization::query()->get());
        foreach ($organizations as $organization) {
            $context->run($organization, function () use (&$errors, &$count) {
                foreach (PosSale::query()->distinct()->pluck('store_id') as $storeId) {
                    $previous = null;
                    $expected = [];
                    PosSale::where('store_id', $storeId)->with('lines')->orderBy('id')->each(function (PosSale $sale) use (&$previous, &$expected, &$errors, &$count) {
                        $count++;
                        $want = ($expected[$sale->year] ?? 0) + 1;
                        if ($sale->sequence !== $want) {
                            $errors[] = "{$sale->number} : numéro attendu n° {$want} pour {$sale->year}.";
                        }
                        $expected[$sale->year] = $sale->sequence;
                        if ($sale->previous_hash !== $previous) {
                            $errors[] = "{$sale->number} : chaînage rompu.";
                        }
                        if (PosService::saleHash($sale) !== $sale->hash) {
                            $errors[] = "{$sale->number} : contenu altéré (empreinte différente).";
                        }
                        $previous = $sale->hash;
                    }, 200);
                }
                foreach (RegisterSession::where('status', 'closed')->distinct()->pluck('store_id') as $storeId) {
                    $previous = null;
                    $grand = 0.0;
                    RegisterSession::where('store_id', $storeId)->where('status', 'closed')->orderBy('year')->orderBy('sequence')->each(function (RegisterSession $z) use (&$previous, &$grand, &$errors) {
                        $grand += (float) $z->total_gross;
                        if ($z->previous_hash !== $previous) {
                            $errors[] = "{$z->number} : chaînage des rapports Z rompu.";
                        }
                        if (PosService::zHash($z) !== $z->hash) {
                            $errors[] = "{$z->number} : rapport Z altéré.";
                        }
                        if (abs($grand - (float) $z->grand_total) > 0.004) {
                            $errors[] = "{$z->number} : grand total perpétuel incohérent.";
                        }
                        $previous = $z->hash;
                    });
                }
            });
        }

        foreach ($errors as $e) {
            $this->error($e);
        }
        if ($errors) {
            return self::FAILURE;
        }
        $this->info("Caisse intègre : {$count} ticket(s) vérifié(s).");

        return self::SUCCESS;
    }
}
