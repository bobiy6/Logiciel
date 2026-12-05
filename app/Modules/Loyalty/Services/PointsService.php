<?php

namespace App\Modules\Loyalty\Services;

use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\User;
use App\Modules\Loyalty\Models\PointTransaction;
use App\Modules\Loyalty\Support\PointsSettings;
use App\Modules\Workshop\Models\Customer;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Solde de points d'un client. Chaque mouvement est écrit dans un journal en ajout seul,
 * sous verrou de la fiche client ; le solde affiché est la copie du dernier solde du journal.
 */
class PointsService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{reason?: ?string, user?: ?User, source?: ?Model, store_id?: ?int, allow_negative?: bool}  $options
     */
    public function record(Customer $customer, string $type, float|string $points, array $options = []): PointTransaction
    {
        $delta = BigDecimal::of((string) $points)->toScale(2, RoundingMode::HalfUp);
        if ($delta->isZero()) {
            throw ValidationException::withMessages(['points' => 'Le nombre de points doit être différent de zéro.']);
        }

        return DB::transaction(function () use ($customer, $type, $delta, $options) {
            $locked = Customer::withTrashed()->lockForUpdate()->findOrFail($customer->id);
            $after = BigDecimal::of((string) $locked->points_balance)->plus($delta);
            if ($after->isNegative() && ! ($options['allow_negative'] ?? false)) {
                throw ValidationException::withMessages(['points' => 'Solde de points insuffisant ('.self::format($locked->points_balance).' disponible(s)).']);
            }

            $transaction = PointTransaction::create([
                'store_id' => $options['store_id'] ?? null,
                'customer_id' => $locked->id,
                'type' => $type,
                'points' => (string) $delta,
                'balance_after' => (string) $after,
                'reason' => $options['reason'] ?? null,
                'source_type' => isset($options['source']) ? $options['source']->getMorphClass() : null,
                'source_id' => ($options['source'] ?? null)?->getKey(),
                'user_id' => ($options['user'] ?? null)?->id,
            ]);
            $locked->forceFill(['points_balance' => (string) $after])->saveQuietly();
            $customer->setAttribute('points_balance', (string) $after);

            return $transaction;
        });
    }

    /** Ajout ou retrait manuel : motif obligatoire, journalisé. */
    public function adjust(Customer $customer, float|string $points, string $reason, User $user, ?int $storeId = null): PointTransaction
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Le motif est obligatoire.']);
        }
        $transaction = $this->record($customer, 'adjustment', $points, ['reason' => $reason, 'user' => $user, 'store_id' => $storeId]);
        $this->audit->log('points.adjusted', $customer, null, ['points' => (string) $transaction->points, 'balance' => (string) $transaction->balance_after, 'reason' => $reason]);

        return $transaction;
    }

    /** Points nécessaires pour payer un montant en euros. */
    public static function pointsFor(float|string $amount): string
    {
        return (string) BigDecimal::of((string) $amount)->dividedBy((string) PointsSettings::value(), 2, RoundingMode::HalfUp);
    }

    public static function format(mixed $points): string
    {
        $n = (float) $points;

        return rtrim(rtrim(number_format($n, 2, ',', ' '), '0'), ',');
    }

    /**
     * Expiration (premier entré, premier sorti) : les points crédités avant la date limite
     * et pas encore consommés (utilisations, ajustements négatifs, expirations précédentes) expirent.
     *
     * @return int nombre de clients concernés
     */
    public function expire(?int $months = null): int
    {
        $months ??= PointsSettings::get('expiry_months');
        if (! $months) {
            return 0;
        }
        $cutoff = now()->subMonths((int) $months);
        $count = 0;

        $customers = PointTransaction::query()->where('points', '>', 0)->where('created_at', '<', $cutoff)->distinct()->pluck('customer_id');
        foreach ($customers as $customerId) {
            $oldCredits = (float) PointTransaction::where('customer_id', $customerId)->where('points', '>', 0)->where('created_at', '<', $cutoff)->sum('points');
            $debits = (float) PointTransaction::where('customer_id', $customerId)->where('points', '<', 0)->sum('points');
            $customer = Customer::withTrashed()->find($customerId);
            $toExpire = min($oldCredits + $debits, (float) $customer?->points_balance);
            if ($customer && $toExpire > 0.004) {
                $this->record($customer, 'expiration', -$toExpire, ['reason' => "Points de plus de {$months} mois"]);
                $count++;
            }
        }

        return $count;
    }
}
