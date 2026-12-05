<?php

namespace App\Modules\Sales\Console;

use App\Modules\Core\Models\Organization;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Services\InvoiceService;
use Illuminate\Console\Command;

/**
 * Vérifie l'intégrité des factures et notes de crédit émises : empreinte de chaque document,
 * chaînage avec le précédent et numérotation sans trou.
 */
class VerifyInvoicesCommand extends Command
{
    protected $signature = 'sales:verify';

    protected $description = 'Vérifie l\'intégrité des factures et notes de crédit émises';

    public function handle(TenantContext $context): int
    {
        $errors = [];
        $organizations = $context->withoutTenant(fn () => Organization::all());

        foreach ($organizations as $organization) {
            $context->run($organization, function () use (&$errors) {
                Invoice::issued()->with('lines')->orderBy('store_id')->orderBy('type')->orderBy('year')->orderBy('sequence')->get()
                    ->groupBy(fn ($i) => $i->store_id.'|'.$i->type)
                    ->each(function ($docs) use (&$errors) {
                        $previous = null;
                        $expected = [];
                        foreach ($docs as $doc) {
                            if ($doc->previous_hash !== $previous) {
                                $errors[] = "{$doc->number} : chaînage rompu.";
                            }
                            if (InvoiceService::computeHash($doc) !== $doc->hash) {
                                $errors[] = "{$doc->number} : contenu modifié (empreinte invalide).";
                            }
                            $next = ($expected[$doc->year] ?? 0) + 1;
                            if ($doc->sequence !== $next) {
                                $errors[] = "{$doc->number} : numéro attendu n° {$next}.";
                            }
                            $expected[$doc->year] = $doc->sequence;
                            $previous = $doc->hash;
                        }
                    });
            });
        }

        if ($errors) {
            foreach ($errors as $e) {
                $this->error($e);
            }

            return self::FAILURE;
        }
        $this->info('Toutes les factures et notes de crédit sont intègres.');

        return self::SUCCESS;
    }
}
