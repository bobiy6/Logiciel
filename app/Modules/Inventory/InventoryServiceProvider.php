<?php

namespace App\Modules\Inventory;

use App\Modules\Inventory\Listeners\SyncStock;
use App\Modules\Inventory\Support\InventoryDashboard;
use App\Modules\Inventory\Support\TicketPartLines;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Module Stock et achats (phase 4) : stock par magasin, pièces des tickets, fournisseurs,
 * commandes et réceptions, rachats d'occasion (registre, TVA sur la marge), étiquettes.
 */
class InventoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([InventoryDashboard::class], 'dashboard.widgets');
        $this->app->tag([TicketPartLines::class], 'sales.ticket_lines');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        Event::subscribe(SyncStock::class);
        Route::middleware('web')->group(__DIR__.'/routes.php');

        if ($this->app->runningInConsole()) {
            $this->commands([Console\VerifyStockCommand::class]);
        }
    }
}
