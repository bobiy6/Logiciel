<?php

namespace App\Modules\Inventory\Console;

use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Vérifie que chaque stock en cache est égal à la somme de ses mouvements. */
class VerifyStockCommand extends Command
{
    protected $signature = 'stock:verify';

    protected $description = 'Contrôle la cohérence entre les niveaux de stock et le journal des mouvements';

    public function handle(TenantContext $context): int
    {
        $errors = $context->withoutTenant(fn () => DB::select(<<<'SQL'
            SELECT l.store_id, l.product_id, l.quantity, coalesce(sum(m.quantity), 0) AS movements
            FROM stock_levels l
            LEFT JOIN stock_movements m ON m.store_id = l.store_id AND m.product_id = l.product_id
            GROUP BY l.id
            HAVING l.quantity <> coalesce(sum(m.quantity), 0)
        SQL));

        foreach ($errors as $e) {
            $this->error("Magasin {$e->store_id}, article {$e->product_id} : stock {$e->quantity} ≠ mouvements {$e->movements}");
        }
        if ($errors) {
            return self::FAILURE;
        }
        $this->info('Tous les stocks correspondent au journal des mouvements.');

        return self::SUCCESS;
    }
}
