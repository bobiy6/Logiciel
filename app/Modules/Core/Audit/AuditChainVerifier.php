<?php

namespace App\Modules\Core\Audit;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Recalcule la chaîne de hash d'une organisation et signale la première rupture.
 */
class AuditChainVerifier
{
    /**
     * @return array{ok: bool, checked: int, broken_at: int|null, reason: string|null}
     */
    public function verify(?int $organizationId): array
    {
        $prev = null;
        $checked = 0;

        $query = DB::table('audit_logs')
            ->when($organizationId === null, fn ($q) => $q->whereNull('organization_id'), fn ($q) => $q->where('organization_id', $organizationId))
            ->orderBy('id');

        foreach ($query->lazyById(500) as $row) {
            $checked++;

            if ($row->prev_hash !== $prev) {
                return ['ok' => false, 'checked' => $checked, 'broken_at' => $row->id, 'reason' => 'Lien de chaînage rompu (ligne supprimée ou insérée).'];
            }

            $record = (array) $row;
            $record['old_values'] = $row->old_values === null ? null : json_decode($row->old_values, true);
            $record['new_values'] = $row->new_values === null ? null : json_decode($row->new_values, true);
            $record['meta'] = $row->meta === null ? null : json_decode($row->meta, true);
            $record['created_at'] = CarbonImmutable::parse($row->created_at)->utc()->format('Y-m-d H:i:s.u');

            if (! hash_equals($row->hash, AuditLogger::computeHash($record))) {
                return ['ok' => false, 'checked' => $checked, 'broken_at' => $row->id, 'reason' => 'Contenu modifié (hash invalide).'];
            }

            $prev = $row->hash;
        }

        return ['ok' => true, 'checked' => $checked, 'broken_at' => null, 'reason' => null];
    }
}
