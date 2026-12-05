<?php

namespace App\Modules\Core\Sequences;

use App\Modules\Core\Models\Store;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Numérotation sans trou par magasin, type et année.
 *
 * Doit être appelé DANS la transaction qui crée le document : la ligne du compteur reste
 * verrouillée jusqu'au commit, et un rollback annule aussi l'incrément (aucun trou).
 */
class SequenceGenerator
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * @return array{number: int, year: int, formatted: string}
     */
    public function next(string $type, Store $store, ?int $year = null, string $pattern = '{store}-{year}-{n:5}'): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('La numérotation doit être faite dans une transaction.');
        }

        $year ??= (int) now($store->timezone ?? config('app.display_timezone'))->format('Y');

        DB::table('document_sequences')->insertOrIgnore([
            'organization_id' => $store->organization_id,
            'store_id' => $store->id,
            'type' => $type,
            'year' => $year,
            'last_number' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $row = DB::table('document_sequences')
            ->where(['store_id' => $store->id, 'type' => $type, 'year' => $year])
            ->lockForUpdate()
            ->first();

        $number = $row->last_number + 1;

        DB::table('document_sequences')->where('id', $row->id)->update(['last_number' => $number, 'updated_at' => now()]);

        $formatted = preg_replace_callback('/\{n:(\d+)\}/', fn ($m) => str_pad((string) $number, (int) $m[1], '0', STR_PAD_LEFT), $pattern);
        $formatted = strtr($formatted, ['{store}' => $store->code, '{year}' => (string) $year]);

        return ['number' => $number, 'year' => $year, 'formatted' => $formatted];
    }
}
