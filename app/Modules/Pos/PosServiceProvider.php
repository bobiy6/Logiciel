<?php

namespace App\Modules\Pos;

use App\Modules\Pos\Models\PosSale;
use App\Modules\Pos\Models\RegisterSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Module Caisse (phase 5) : caisses par magasin, sessions avec fond de caisse, ventes au comptoir
 * (ticket figé et chaîné ou facture), remboursements, mouvements d'espèces, rapports X/Z, archive.
 */
class PosServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([Support\PosDashboard::class], 'dashboard.widgets');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        Route::model('session', RegisterSession::class);
        Route::model('sale', PosSale::class);
        Route::middleware('web')->group(__DIR__.'/routes.php');

        if ($this->app->runningInConsole()) {
            $this->commands([Console\VerifyPosCommand::class]);
        }
    }
}
