<?php

namespace App\Modules\Messaging;

use App\Modules\Messaging\Listeners\NotifyCustomers;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Module Messages (phase 5) : SMS et WhatsApp par un fournisseur configurable (identifiants chiffrés),
 * notifications de statut, envoi manuel depuis un ticket, demandes d'avis Google après retrait.
 */
class MessagingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        Event::subscribe(NotifyCustomers::class);
        Route::middleware('web')->group(__DIR__.'/routes.php');

        if ($this->app->runningInConsole()) {
            $this->commands([Console\SendReviewRequestsCommand::class]);
        }
    }
}
