# CLAUDE.md — Atelier (logiciel de gestion pour magasins de réparation informatique)

Lire avant toute modification. Références complètes :
- `docs/CAHIER_DES_CHARGES.md` — besoins fonctionnels.
- `docs/ARCHITECTURE.md` — architecture validée, schéma de données, feuille de route.
- `docs/DECISIONS.md` — choix techniques pris en cours de route (et questions ouvertes).

## Le projet en bref
Application web SaaS (ou installée chez un seul magasin, même code) pour magasins de réparation
informatique en **Belgique** et en **France** : clients, tickets, devis, factures, stock, achats,
points, contrats, caisse, portail client. Interface en français.

## Stack
- Laravel 13 (PHP 8.3), Vue 3 + Inertia 3 + Tailwind CSS 4 (Vite).
- PostgreSQL 16 (obligatoire, y compris pour les tests : triggers et séquences en dépendent).
- Redis + Laravel Horizon (files d'attente), Laravel Reverb (temps réel, phase 2).
- spatie/laravel-permission v8 en mode *teams* (`organization_id` = équipe).
- Gotenberg (PDF, phase 3), Caddy (HTTPS automatique), Docker Compose.
- Tests : Pest 4. CI : GitHub Actions (`.github/workflows/ci.yml`).

## Structure du code
- `app/Modules/<Module>/` : un dossier par module (Models, Http, Policies, Services, Database/Migrations).
  Les migrations de module sont chargées par le ServiceProvider du module.
- `resources/js/Pages/<Module>/` : écrans Inertia du module.
- `tests/Feature/<Module>/`, `tests/Unit/<Module>/` : tests du module.
- `app/Modules/Core/Countries/` : packs pays (BE, FR). **Jamais de règle de pays en dur ailleurs.**
- `docker/`, `docker-compose.yml`, `install.sh`, `scripts/manage.sh` : déploiement.

## Règles non négociables
1. **Séparation des données par organisation.** Tout modèle métier utilise le trait
   `BelongsToOrganization` (scope global + remplissage automatique de `organization_id`).
   Sans contexte d'organisation (`TenantContext`), les requêtes ne renvoient **rien** (fail-closed).
   Le contournement se fait uniquement via `TenantContext::withoutTenant()` (console, installation).
   Les tables liées à un lieu portent aussi `store_id`. Chaque nouveau modèle a un test d'isolation.
2. **Journal d'audit en ajout seul.** `audit_logs` est protégée par un trigger PostgreSQL qui
   interdit UPDATE/DELETE, et chaque ligne est chaînée par hash (`php artisan audit:verify`).
   Toute action sensible passe par `AuditLogger`.
3. **Documents comptables figés** (factures, notes de crédit, tickets de caisse — phases 3 et 5) :
   aucune modification ni suppression après émission, corrections par note de crédit, copie
   des données (client, prix, TVA) au moment de l'émission. À garantir aussi au niveau base (triggers).
4. **Numérotation sans trou**, par magasin et par année, garantie par la base (table de séquences
   verrouillée `SELECT ... FOR UPDATE` dans la transaction d'émission — jamais de séquence PostgreSQL
   native, qui peut laisser des trous).
5. **Aucun secret dans Git** : `.env` exclu, `.env.example` et `install.conf.example` sans valeur
   sensible. Les secrets sont générés par `install.sh`.
6. **Permissions fines** : `<module>.<action>` (view, create, update, delete, export…), déclarées
   dans `app/Modules/Core/Permissions/PermissionRegistry.php`, synchronisées par
   `php artisan permissions:sync`. Le grade « Manager » a toujours tous les droits et ne peut être
   supprimé ; une organisation garde toujours au moins un manager actif.
7. Prix d'achat et notes internes **jamais** exposés au portail client.

## Commandes utiles
- Tests : `php artisan test` (ou `vendor/bin/pest`). Base de test : `atelier_test` (voir `phpunit.xml`).
- Style : `vendor/bin/pint`.
- Front : `npm run dev` / `npm run build`.
- Installation des données de départ : `php artisan atelier:install --help`.

- Démo locale : `php artisan migrate:fresh --seed` (manager@demo.test / password).
- Intégrité de l'audit : `php artisan audit:verify`. Droits : `php artisan permissions:sync`.
- Production : `install.sh` (installation, relançable), `scripts/manage.sh update|backup|restore`.

## Pièges connus
- `SetTenantContext` doit passer avant `SubstituteBindings` (configuré dans `bootstrap/app.php`),
  sinon le scope fail-closed renvoie 404 pour tout modèle de route.
- `Role` n'a pas de scope global (le cache de spatie doit voir tous les grades) : toujours passer par
  `Role::forCurrentOrganization()` et vérifier `organization_id` dans les contrôleurs.
- Les valeurs du `.env` écrites par `install.sh` sont entre apostrophes (lues littéralement par
  Laravel ET Docker Compose).

## Phase en cours
- **Phase 1 — Socle : terminée.**
- **Phase 2 — Atelier : terminée** (module `app/Modules/Workshop` : clients, appareils + historique IMEI/série,
  tickets numérotés sans trou, statuts configurables, notes internes/messages client, e-mails automatiques,
  bon de dépôt avec QR et étiquette, portail client `/suivi/{token}`, code de déverrouillage chiffré, checklist,
  photos, signatures tablette, garantie, chronomètre, relances `tickets:send-reminders`, import CSV ; 115 tests).
  Démo : `php artisan migrate:fresh --seed`. Décisions D20–D25 dans `docs/DECISIONS.md`.
- **Phase 3 — Ventes : terminée** (module `app/Modules/Sales` : catalogue, grille de tarifs par modèle (devis en un clic
  depuis un ticket), devis signés en ligne, factures figées (triggers, hash chaîné, `sales:verify`), notes de crédit,
  acomptes, paiements, rappels `sales:send-reminders`, PDF dompdf avec QR de paiement, exports FEC/CSV, VIES).
  Décisions D26–D34.
- **Phase 4 — Stock et achats : terminée** (module `app/Modules/Inventory` : stock par magasin avec journal de mouvements
  en ajout seul et `stock:verify`, réservations de pièces par ticket, fournisseurs, commandes numérotées avec réceptions partielles,
  suggestions de commande, rachats d'occasion (registre / livre de police) avec TVA sur la marge, étiquettes Code 128, import CSV).
  Décisions D35–D42. Couplage avec les ventes par événements (`InvoiceIssued`, `TicketClosed`).
- **Phase 5 — Caisse, points, contrats, relation client : terminée** (modules `Loyalty`, `Contracts`, `Pos`, `Messaging`,
  `Appointments` : points avec journal et `points:verify`, contrats avec heures et reconduction `contracts:process`, caisse avec
  sessions, tickets figés chaînés, rapports X/Z et `pos:verify`, SMS/WhatsApp (journal ou Twilio, jeton chiffré), demandes d'avis
  `reviews:send`, rendez-vous en ligne `/rdv/{clé}` avec rappels `appointments:remind`). Décisions D43–D50.
  NF525 non certifiée (voir D46).
- **Interface** : thème par utilisateur (Clair, Anthracite, Bleu nuit) dans « Mon compte » (`/account`), tableau de bord à tuiles. Décisions D51–D52.
- **Prochaine : phase 6** — packs pays et finitions (Peppol, facture électronique FR, statistiques, sauvegardes, commissions).
