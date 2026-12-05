<?php

namespace App\Modules\Appointments;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Module Rendez-vous (phase 5) : créneaux par magasin, réservation en ligne (portail ou site),
 * confirmation et lien d'annulation, rappel la veille, agenda de l'équipe, accueil en ticket.
 */
class AppointmentsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        Route::middleware('web')->group(__DIR__.'/routes.php');

        if ($this->app->runningInConsole()) {
            $this->commands([Console\SendAppointmentRemindersCommand::class]);
        }
    }
}
