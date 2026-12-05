<?php

namespace App\Modules\Loyalty;

use App\Modules\Loyalty\Listeners\SyncPoints;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Module Points (phase 5) : solde de points par client (1 point = 1 € par défaut), packs vendus
 * sur facture ou en caisse, paiement en points des services autorisés, ajustements motivés, expiration.
 */
class LoyaltyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        Event::subscribe(SyncPoints::class);
        Route::middleware('web')->group(__DIR__.'/routes.php');

        if ($this->app->runningInConsole()) {
            $this->commands([Console\ExpirePointsCommand::class, Console\VerifyPointsCommand::class]);
        }
    }
}
