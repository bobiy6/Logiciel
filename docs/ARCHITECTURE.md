# Architecture validée

## Stack
| Couche | Choix | Pourquoi |
|---|---|---|
| Backend | Laravel (dernière version stable) | Files d'attente, e-mails entrants et sortants, tâches planifiées, tests natifs |
| Interface | Vue 3 + Inertia + Tailwind CSS | Rapide, sans API séparée, responsive pour tablette |
| Base de données | PostgreSQL | Fiable pour la compta, transactions solides, numérotation sans trou |
| Cache et files | Redis + Laravel Horizon | E-mails et tâches lourdes en arrière-plan, suivi des erreurs |
| Temps réel | Laravel Reverb | Statut des tickets en direct sur le portail |
| Permissions | spatie/laravel-permission | Grades et droits fins modifiables par le manager |
| PDF | Gotenberg en conteneur | Factures et bons de dépôt fidèles |
| Serveur web | Caddy | HTTPS automatique |
| Installation | Docker Compose + script bash | Une commande sur serveur vierge |
| Tests et CI | Pest + GitHub Actions | Tests à chaque envoi |

## Organisation des données
- Organisation (société cliente du logiciel) → un ou plusieurs magasins → des postes de caisse.
- Chaque table métier porte organization_id ; les tables liées à un lieu portent aussi store_id. Un filtre automatique empêche toute lecture des données d'une autre organisation, vérifié par des tests.
- Le même code sert à une installation chez un seul magasin ou à un hébergement SaaS.

## Modules (un dossier par module : tables, écrans, droits, tests)
1. Noyau : organisations, magasins, utilisateurs, grades, permissions, journal d'audit, paramètres, options activables.
2. Clients : particuliers et professionnels, appareils, comptes portail.
3. Tickets : réparations, statuts, notes internes, messages publics, photos, bon de dépôt.
4. Communication : modèles d'e-mails, envois automatiques, réponses e-mail rattachées au ticket, historique.
5. Catalogue : produits, services, forfaits.
6. Stock : pièces, emplacements, mouvements, réservations, alertes.
7. Achats : fournisseurs, commandes, réceptions.
8. Ventes : devis, factures, notes de crédit, paiements, rappels.
9. Points : soldes, packs, consommation, ajustements.
10. Contrats : abonnements, heures incluses, renouvellements.
11. Caisse : sessions, ventes comptoir, clôtures.
12. Portail client : espace séparé, accès limité.
13. Rapports : tableau de bord et statistiques.

## Couche pays
- Un « pack pays » par pays (Belgique, France) : TVA, mentions légales, format des numéros d'entreprise, modèles de documents, exports comptables, facture électronique, règles de caisse.
- Le noyau appelle le pack du pays du magasin, jamais de règle de pays en dur. Ajouter un pays = ajouter un pack.

## Règles qui protègent la compta
- Factures, notes de crédit et tickets de caisse figés à l'émission : aucune modification, aucune suppression.
- Numérotation séquentielle sans trou, par magasin et par année, garantie par la base de données.
- Chaque document émis garde une copie de ses données (client, prix, TVA) au moment de l'émission.

## Schéma de base de données (tables principales)
| Module | Tables | Points clés |
|---|---|---|
| Noyau | organizations, stores, users, roles, permissions, role_has_permissions, settings, feature_flags, audit_logs | audit_logs en ajout seul |
| Clients | customers, customer_addresses, customer_contacts, devices, portal_accounts | particulier ou pro ; TVA vérifiée VIES ; mot de passe d'appareil chiffré |
| Tickets | tickets, ticket_statuses, ticket_events, ticket_notes, ticket_messages, ticket_attachments, ticket_items | notes = interne, messages = public ; items = pièces et main-d'œuvre |
| Communication | email_templates, email_logs, inbound_emails, notifications | réponse e-mail rattachée au ticket par une adresse unique |
| Catalogue | products, product_categories, services, price_lists, tax_rates | prix d'achat jamais exposé au portail |
| Stock | stock_items, stock_locations, stock_movements, stock_reservations | stock calculé à partir des mouvements |
| Achats | suppliers, purchase_orders, purchase_order_lines, goods_receipts | réception partielle met à jour stock et tickets |
| Ventes | quotes, quote_lines, invoices, invoice_lines, credit_notes, credit_note_lines, payments, payment_allocations, document_sequences, einvoice_transmissions | documents figés ; séquence sans trou |
| Points | point_accounts, point_transactions, point_packs | solde = somme des transactions ; motif obligatoire |
| Contrats | contracts, contract_plans, contract_usages, contract_renewals | heures consommées par les tickets |
| Caisse | registers, register_sessions, pos_sales, pos_sale_lines, pos_payments, cash_movements, register_closures | chaînage des ventes (inaltérabilité France) |
| Portail | portal_sessions, quote_signatures | signature horodatée avec IP |

## Feuille de route
1. Socle : Laravel, Docker, script d'installation, CI, organisations, magasins, utilisateurs, grades, permissions, journal d'audit.
2. Atelier : clients, appareils, tickets, statuts, notes et messages, bon de dépôt avec QR code, e-mails automatiques, portail client. Ajouts : code de déverrouillage chiffré, checklist et photos d'entrée, signature sur tablette, garantie de réparation, temps passé, recherche par série/IMEI, relance des appareils non récupérés, import CSV des clients, interface téléphone.
3. Ventes : catalogue, devis avec signature, factures, notes de crédit, paiements, rappels, PDF, exports comptables. Ajout : grille de tarifs par modèle.
4. Stock et achats : pièces, mouvements, réservations, fournisseurs, commandes, réceptions. Ajouts : rachat et revente d'occasion (TVA sur la marge), étiquettes code-barres, suggestion de commande, import du stock.
5. Points, contrats et caisse. Ajouts : SMS et WhatsApp, demande d'avis Google, prise de rendez-vous en ligne.
6. Packs pays et finitions : règles Belgique et France, Peppol, facture électronique française, caisse française, tableau de bord, statistiques, sauvegardes. Ajout : objectifs et commissions.
La phase 6 doit être relue par un comptable belge et un comptable français avant la vente.

## Questions encore ouvertes (pose-les-moi quand elles deviennent bloquantes)
- Modèle de vente : installation chez chaque magasin, hébergement SaaS, ou les deux ?
- Langues : français seulement, ou aussi néerlandais ?
- ~~Points : date d'expiration ? Paiement mixte points + euros ?~~ Réglé en phase 5 (D43) : expiration réglable, paiement mixte autorisé.
- Un ticket peut-il contenir plusieurs appareils ?
- Logiciels comptables à cibler en premier pour les exports.
