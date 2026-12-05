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

// Relance des appareils prêts mais non récupérés (30 / 60 / 90 jours par défaut).
Schedule::command('tickets:send-reminders')->dailyAt('10:05')->onOneServer();

// Devis sans réponse, devis expirés, rappels de paiement des factures échues.
Schedule::command('sales:send-reminders')->dailyAt('09:35')->onOneServer();

// Points : expiration (si activée dans les réglages).
Schedule::command('points:expire')->dailyAt('02:40')->onOneServer();

// Contrats : alertes « bientôt expiré », reconduction automatique, expiration.
Schedule::command('contracts:process')->dailyAt('07:10')->onOneServer();

// Demandes d'avis Google programmées après les retraits.
Schedule::command('reviews:send')->everyFifteenMinutes()->onOneServer();

// Rendez-vous : rappel la veille.
Schedule::command('appointments:remind')->hourlyAt(20)->onOneServer();
