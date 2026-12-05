<?php

namespace App\Modules\Workshop\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TicketStatus extends Model
{
    use Auditable, BelongsToOrganization;

    public const COLORS = ['slate', 'sky', 'indigo', 'violet', 'amber', 'orange', 'emerald', 'red'];

    protected $fillable = ['name', 'color', 'position', 'is_default', 'is_ready', 'is_closed', 'notify_customer', 'customer_message', 'notify_sms', 'sms_message'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_ready' => 'boolean', 'is_closed' => 'boolean', 'notify_customer' => 'boolean'];
    }

    /** Statuts créés pour chaque nouvelle organisation. */
    public static function defaults(): array
    {
        return [
            ['name' => 'Nouveau', 'color' => 'slate', 'is_default' => true],
            ['name' => 'En diagnostic', 'color' => 'sky'],
            ['name' => 'En attente d\'accord du client', 'color' => 'amber', 'notify_customer' => true,
                'customer_message' => 'Le diagnostic de votre appareil est terminé. Nous attendons votre accord pour lancer la réparation.'],
            ['name' => 'En attente de pièces', 'color' => 'orange', 'notify_customer' => true,
                'customer_message' => 'Nous avons commandé les pièces nécessaires à la réparation de votre appareil.'],
            ['name' => 'En réparation', 'color' => 'indigo'],
            ['name' => 'Prêt à récupérer', 'color' => 'emerald', 'is_ready' => true, 'notify_customer' => true,
                'customer_message' => 'Bonne nouvelle : votre appareil est prêt ! Vous pouvez venir le récupérer au magasin.'],
            ['name' => 'Non réparable', 'color' => 'red', 'is_ready' => true, 'notify_customer' => true,
                'customer_message' => 'Malheureusement, votre appareil n\'a pas pu être réparé. Vous pouvez venir le récupérer au magasin.'],
            ['name' => 'Restitué', 'color' => 'violet', 'is_closed' => true],
            ['name' => 'Annulé', 'color' => 'slate', 'is_closed' => true],
        ];
    }

    /** Crée les statuts par défaut si l'organisation courante n'en a aucun. */
    public static function ensureDefaults(): void
    {
        if (self::query()->exists()) {
            return;
        }
        foreach (self::defaults() as $i => $status) {
            self::create($status + ['position' => $i + 1]);
        }
    }

    public static function defaultStatus(): self
    {
        self::ensureDefaults();

        return self::query()->where('is_default', true)->orderBy('position')->first()
            ?? self::query()->orderBy('position')->firstOrFail();
    }

    /** Statut utilisé à la restitution de l'appareil. */
    public static function pickupStatus(): ?self
    {
        return self::query()->where('is_closed', true)->orderBy('position')->first();
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'status_id');
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
