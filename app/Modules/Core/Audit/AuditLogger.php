<?php

namespace App\Modules\Core\Audit;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Organization;
use App\Modules\Core\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Seul point d'écriture du journal d'audit.
 *
 * Chaque entrée est chaînée à la précédente de la même organisation :
 *   hash = sha256(prev_hash | contenu canonique de l'entrée)
 * Un verrou consultatif PostgreSQL sérialise les écritures d'une même organisation
 * pour garantir une chaîne linéaire même en cas d'accès concurrents.
 */
class AuditLogger
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     * @param  array<string, mixed>  $meta
     */
    public function log(
        string $action,
        ?Model $subject = null,
        ?array $old = null,
        ?array $new = null,
        array $meta = [],
        ?int $organizationId = null,
    ): AuditLog {
        $organizationId ??= $subject?->getAttribute('organization_id')
            ?? ($subject instanceof Organization ? $subject->getKey() : null)
            ?? $this->context->organizationId();

        $user = Auth::user();
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        $record = [
            'organization_id' => $organizationId,
            'store_id' => $this->context->storeId(),
            'user_id' => $user?->getAuthIdentifier(),
            'user_name' => $user?->name ?? (app()->runningInConsole() ? 'console' : null),
            'action' => $action,
            'subject_type' => $subject ? $subject->getMorphClass() : null,
            'subject_id' => $subject?->getKey(),
            'subject_label' => $subject && method_exists($subject, 'auditLabel') ? mb_substr((string) $subject->auditLabel(), 0, 255) : null,
            'old_values' => $old ? self::canonicalize($old) : null,
            'new_values' => $new ? self::canonicalize($new) : null,
            'meta' => self::canonicalize(array_filter($meta + [
                'ip' => $request?->ip(),
                'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
            ], fn ($v) => $v !== null)) ?: null,
            'created_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u'),
        ];

        $id = DB::transaction(function () use ($record, $organizationId) {
            DB::select('SELECT pg_advisory_xact_lock(?, ?)', [91827, $organizationId ?? 0]);

            $prev = DB::table('audit_logs')
                ->when($organizationId === null, fn ($q) => $q->whereNull('organization_id'), fn ($q) => $q->where('organization_id', $organizationId))
                ->orderByDesc('id')
                ->value('hash');

            $record['prev_hash'] = $prev;
            $record['hash'] = self::computeHash($record);

            return DB::table('audit_logs')->insertGetId(array_merge($record, [
                'old_values' => self::encode($record['old_values']),
                'new_values' => self::encode($record['new_values']),
                'meta' => self::encode($record['meta']),
                'created_at' => $record['created_at'].'+00:00',
            ]));
        });

        return $this->context->withoutTenant(fn () => AuditLog::findOrFail($id));
    }

    /**
     * @param  array<string, mixed>  $record
     */
    public static function computeHash(array $record): string
    {
        $payload = [
            'organization_id' => $record['organization_id'] === null ? null : (int) $record['organization_id'],
            'store_id' => $record['store_id'] === null ? null : (int) $record['store_id'],
            'user_id' => $record['user_id'] === null ? null : (int) $record['user_id'],
            'user_name' => $record['user_name'],
            'action' => $record['action'],
            'subject_type' => $record['subject_type'],
            'subject_id' => $record['subject_id'] === null ? null : (int) $record['subject_id'],
            'subject_label' => $record['subject_label'],
            'old_values' => $record['old_values'] === null ? null : self::canonicalize($record['old_values']),
            'new_values' => $record['new_values'] === null ? null : self::canonicalize($record['new_values']),
            'meta' => $record['meta'] === null ? null : self::canonicalize($record['meta']),
            'created_at' => $record['created_at'],
        ];

        return hash('sha256', ($record['prev_hash'] ?? '').'|'.self::encode($payload));
    }

    /**
     * Tri récursif des clés : le JSONB de PostgreSQL ne conserve pas l'ordre des clés,
     * le hash doit donc porter sur une forme canonique.
     */
    public static function canonicalize(mixed $value): mixed
    {
        if (is_array($value)) {
            if (! array_is_list($value)) {
                ksort($value, SORT_STRING);
            }

            return array_map(self::canonicalize(...), $value);
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format(DATE_ATOM);
        }

        if (is_float($value)) {
            return (string) $value;
        }

        return $value;
    }

    private static function encode(mixed $value): ?string
    {
        return $value === null ? null : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
