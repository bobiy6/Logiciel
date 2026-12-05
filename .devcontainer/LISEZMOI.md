# Démo Atelier dans Codespaces

Le premier démarrage prend quelques minutes (installation). Ensuite :

1. Ouvrez l'onglet **Ports** (en bas), ligne **Atelier (8000)**, cliquez sur l'icône 🌐.
2. Connectez-vous avec un compte de démonstration (mot de passe `password`) :

| Compte | Grade |
|---|---|
| manager@demo.test | Manager (tout) |
| compta@demo.test | Comptabilité |
| tech@demo.test | Technicien |
| vente@demo.test | Vendeur / accueil |
| manager-fr@demo.test | Manager d'une autre société (France) |

Les e-mails (invitations, mot de passe oublié) ne sont pas envoyés : ils sont écrits dans
`storage/logs/laravel.log`.

Remettre la démo à zéro : `php artisan migrate:fresh --seed` dans le terminal.
Relancer le logiciel s'il est arrêté : `bash .devcontainer/start.sh`.

L'adresse du port est privée (visible seulement par vous, connecté à GitHub) sauf si vous la
rendez publique dans l'onglet Ports. Pensez à arrêter le Codespace après vos tests
(github.com/codespaces) pour ne pas consommer votre quota gratuit.
