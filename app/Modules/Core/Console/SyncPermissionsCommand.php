<?php

namespace App\Modules\Core\Console;

use App\Modules\Core\Services\PermissionSynchronizer;
use Illuminate\Console\Command;

class SyncPermissionsCommand extends Command
{
    protected $signature = 'permissions:sync';

    protected $description = 'Synchronise les droits du code avec la base et complète les grades par défaut.';

    public function handle(PermissionSynchronizer $sync): int
    {
        $sync->syncAll();
        $this->info('Droits et grades synchronisés.');

        return self::SUCCESS;
    }
}
