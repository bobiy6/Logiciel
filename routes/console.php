<?php

use Illuminate\Support\Facades\Schedule;

/*
| Tâches planifiées (conteneur « scheduler »).
*/

// Métriques du tableau de bord Horizon.
Schedule::command('horizon:snapshot')->everyFiveMinutes();

// Vérification quotidienne de l'intégrité du journal d'audit (erreur journalisée si rupture).
Schedule::command('audit:verify')->dailyAt('03:15')->onOneServer();

// Purge des jetons de réinitialisation expirés.
Schedule::command('auth:clear-resets')->daily();
