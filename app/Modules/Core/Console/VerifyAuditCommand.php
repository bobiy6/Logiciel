<?php

namespace App\Modules\Core\Console;

use App\Modules\Core\Audit\AuditChainVerifier;
use App\Modules\Core\Models\Organization;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Console\Command;

class VerifyAuditCommand extends Command
{
    protected $signature = 'audit:verify {--organization= : ID d\'une organisation (toutes par défaut)}';

    protected $description = 'Vérifie l\'intégrité (chaînage par hash) du journal d\'audit.';

    public function handle(AuditChainVerifier $verifier, TenantContext $context): int
    {
        $ids = $this->option('organization')
            ? [(int) $this->option('organization')]
            : [null, ...$context->withoutTenant(fn () => Organization::orderBy('id')->pluck('id')->all())];

        $failed = false;
        foreach ($ids as $id) {
            $r = $verifier->verify($id);
            $label = $id === null ? 'plateforme' : "organisation #{$id}";
            if ($r['ok']) {
                $this->info("✔ {$label} : {$r['checked']} entrées intègres.");
            } else {
                $failed = true;
                $this->error("✘ {$label} : rupture à l'entrée #{$r['broken_at']} — {$r['reason']}");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
