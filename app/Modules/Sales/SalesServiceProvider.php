<?php

namespace App\Modules\Sales;

use App\Modules\Sales\Support\SalesDashboard;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Module Ventes (phase 3) : catalogue, grille de tarifs, devis, factures, notes de crédit,
 * paiements, PDF, exports comptables.
 */
class SalesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([SalesDashboard::class], 'dashboard.widgets');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'sales');

        Route::middleware('web')->group(__DIR__.'/routes.php');

        if ($this->app->runningInConsole()) {
            $this->commands([Console\SendSalesRemindersCommand::class, Console\VerifyInvoicesCommand::class]);
        }
    }
}
