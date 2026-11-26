<?php

namespace App\Modules\Core\Audit;

use Illuminate\Database\Eloquent\Model;

/**
 * Trace automatiquement création, modification, suppression et restauration d'un modèle.
 * Les attributs sensibles (mots de passe, jetons) ne sont jamais copiés dans le journal.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn (Model $model) => $model->writeAudit('created', null, $model->auditableAttributes($model->getAttributes())));

        static::updated(function (Model $model) {
            $changes = $model->auditableAttributes($model->getChanges());
            unset($changes['updated_at']);
            if ($changes === []) {
                return;
            }
            $old = array_intersect_key($model->auditableAttributes($model->getOriginal()), $changes);
            $model->writeAudit('updated', $old, $changes);
        });

        static::deleted(fn (Model $model) => $model->writeAudit('deleted', $model->auditableAttributes($model->getOriginal()), null));

        if (method_exists(static::class, 'restored')) {
            static::restored(fn (Model $model) => $model->writeAudit('restored', null, null));
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function auditableAttributes(array $attributes): array
    {
        $exclude = array_merge(
            $this->getHidden(),
            property_exists($this, 'auditExclude') ? $this->auditExclude : [],
            ['created_at', 'updated_at']
        );

        $clean = array_diff_key($attributes, array_flip($exclude));

        foreach ($clean as $key => $value) {
            if (is_string($value) && json_validate($value) && in_array($this->getCasts()[$key] ?? null, ['array', 'json', 'object'], true)) {
                $clean[$key] = json_decode($value, true);
            }
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    protected function writeAudit(string $event, ?array $old, ?array $new): void
    {
        $action = $this->auditPrefix().'.'.$event;
        app(AuditLogger::class)->log($action, $this, $old, $new);
    }

    protected function auditPrefix(): string
    {
        return property_exists($this, 'auditPrefix') ? $this->auditPrefix : $this->getTable();
    }
}
