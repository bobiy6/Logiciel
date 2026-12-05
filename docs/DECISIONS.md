# Décisions techniques et questions ouvertes

Ce fichier liste les choix faits sans validation explicite, pour pouvoir les revoir.
Mettre à jour à chaque phase.

## Phase 1 — choix effectués

| # | Sujet | Choix | Pourquoi / alternative |
|---|---|---|---|
| D1 | Nom de travail | « Atelier » (`APP_NAME`, modifiable) | Le nom commercial n'est pas encore fixé. |
| D2 | Version Laravel | Laravel 13 (stable), PHP 8.3, Inertia 3, Tailwind 4, Pest 4 | Dernières versions stables à la date du projet. |
| D3 | Serveur web | **FrankenPHP** (Caddy intégré à PHP) dans l'image applicative | Respecte « Caddy + HTTPS automatique » avec un conteneur de moins ; même image pour web, Horizon et planificateur. |
| D4 | Modèle de vente | Code prêt pour **les deux** : une installation = une organisation créée par `install.sh` ; le SaaS ajoutera plus tard une inscription qui appelle le même `OrganizationProvisioner`. | Question ouverte Q1 ci-dessous. |
| D5 | Séparation des données | Filtre applicatif « fail-closed » (`BelongsToOrganization`) + tests d'isolation. Sans organisation courante : aucune ligne. | Row Level Security PostgreSQL envisageable en complément pour le SaaS (défense en profondeur). |
| D6 | Utilisateurs | Un utilisateur appartient à **une seule** organisation ; e-mail unique sur toute la plateforme. Accès aux magasins par affectation (un manager voit tous les magasins). | Plus simple et plus sûr ; un même humain dans deux sociétés aura deux comptes. |
| D7 | Grades | spatie/laravel-permission en mode *teams* (équipe = organisation). Droits fins `module.action` définis dans le code (`PermissionRegistry`), grades par organisation modifiables. Les droits des phases futures sont déjà déclarés pour préparer les grades. | Le manager peut créer ses grades dès maintenant. |
| D8 | Anti-escalade | Un non-manager ne peut ni attribuer un grade contenant des droits qu'il n'a pas, ni accorder de tels droits à un grade, ni modifier un manager. Le grade Manager est verrouillé (tous les droits). Une organisation garde toujours au moins un manager actif. | Sécurité. |
| D9 | Journal d'audit | Table en ajout seul protégée par **trigger PostgreSQL** (UPDATE/DELETE/TRUNCATE refusés) + **chaînage par hash** SHA-256 par organisation, vérifié chaque nuit (`audit:verify`). Mots de passe et jetons jamais journalisés. | Détecte même une altération faite par un administrateur de base qui désactive le trigger. |
| D10 | Suppressions | Utilisateurs et magasins : suppression **logique** (archivage), car l'historique et les futurs documents comptables y sont rattachés. | Conformité et traçabilité. |
| D11 | Pays d'un magasin | Figé à la création (règle appliquée dans le modèle et l'écran). | Il détermine les règles comptables. |
| D12 | Fuseau horaire | Stockage en UTC, affichage dans le fuseau du magasin / navigateur. | Standard. |
| D13 | Langue | Interface en français uniquement, textes prêts à être extraits pour le néerlandais. | Question ouverte Q2. |
| D14 | Invitations | Un utilisateur créé sans mot de passe reçoit un lien sécurisé (jeton de réinitialisation, 60 min) pour choisir le sien. | Le manager ne connaît jamais le mot de passe. |
| D15 | Installation | `install.sh` lit un fichier `KEY=VALUE` **sans l'exécuter** (pas de `source`), sauvegarde ses réponses (hors mots de passe) dans `install.conf` (droits 600) pour les relances. Les secrets (`APP_KEY`, mots de passe base et Redis) sont générés une seule fois. Migrations lancées par le script, jamais au démarrage d'un conteneur (pas de course). | Idempotence et sécurité. |
| D16 | Sauvegardes | `manage.sh backup` : `pg_dump` + fichiers + `.env` (clé de chiffrement) dans une archive datée (droits 600), rotation 14. `update` sauvegarde toujours avant de migrer. | Copie hors serveur à prévoir (phase 6 : envoi automatique S3/SFTP). |
| D17 | Polices | Pas de police externe (CDN) : polices système. | RGPD (pas d'appel à un tiers). |
| D18 | Statuts de tickets, client portail | Reportés en phase 2 comme prévu (le grade « Client » sera un espace et une authentification séparés, pas un grade du personnel). | Isolation stricte du portail. |

## Points légaux à faire valider (avant la phase 6)

À confirmer par un comptable belge et un comptable français — je ne fais ici que signaler :

- **Belgique — facturation électronique B2B obligatoire via Peppol (UBL / PEPPOL BIS 3.0)
  depuis le 1er janvier 2026**, avec e-reporting annoncé pour 2028. Comme ce logiciel sera vendu
  après cette date, Peppol est indispensable dès la première vente à des clients belges
  assujettis : envisager d'avancer cette partie (phase 3 plutôt que 6).
- **France — réforme de la facturation électronique** : réception obligatoire pour toutes les
  entreprises au 1er septembre 2026 ; émission obligatoire pour les grandes et moyennes entreprises
  au 1er septembre 2026, pour les PME et micro-entreprises au 1er septembre 2027, via une
  plateforme agréée (PA, ex-PDP). À confirmer : calendrier exact, choix de la plateforme partenaire.
- **France — logiciel de caisse** : la loi de finances 2025 a supprimé l'attestation individuelle
  de l'éditeur ; une **certification par un organisme accrédité** (NF525 ou équivalent) serait
  exigée. À confirmer, car cela implique un coût et un délai de certification.
- **Taux de TVA** pré-remplis (BE 21/12/6/0, FR 20/10/5,5/2,1/0) : à vérifier, en particulier
  les éventuelles modifications belges de 2026.
- **Rachat d'occasion** : régime de TVA sur la marge (BE art. 58 §4 CTVA, FR art. 297 A CGI),
  mentions obligatoires sur facture, tenue d'un registre de police / livre de police (objets
  mobiliers d'occasion) et conservation de la pièce d'identité du vendeur : à valider avant la phase 4.
- **RGPD** : code de déverrouillage (donnée sensible, chiffrée, effacée à la clôture), photos des
  appareils (peuvent montrer des données personnelles), demande d'avis Google et SMS/WhatsApp
  (consentement explicite du client), durée de conservation des pièces d'identité.
- Validation des numéros : BCE (modulo 97), SIREN/SIRET (Luhn), clé TVA FR — contrôle de forme
  seulement, plus un bouton de vérification VIES (phase 3).
- **Mentions des factures** (phase 3) : retard de paiement B2B (BE loi du 2 août 2002 ; FR L441-10,
  indemnité de 40 €), franchise (BE art. 56bis, FR art. 293 B), autoliquidation intra-UE, export ;
  plafonds d'espèces (BE 3 000 €, FR 1 000 €) ; plan comptable par défaut (PCMN / PCG) : à valider.

## Questions ouvertes (non bloquantes pour la phase 1)

| # | Question | Bloque | Hypothèse actuelle |
|---|---|---|---|
| Q1 | Modèle de vente : installation chez chaque magasin, SaaS, ou les deux ? | Inscription en ligne, facturation de l'abonnement, sauvegardes centralisées | Les deux (D4). |
| Q2 | Néerlandais nécessaire (Flandre, Bruxelles) ? | Phase 2 (e-mails clients, portail, documents) | **Appliqué en phase 2 :** français seul ; textes regroupés pour une traduction ultérieure. À reconfirmer. |
| Q3 | Points : expiration ? Paiement mixte points + euros ? | Phase 5 | — |
| Q4 | Un ticket peut-il contenir plusieurs appareils ? | **Phase 2** (modèle des tickets) | **Appliqué en phase 2 :** un appareil par ticket ; un retour sous garantie est lié au ticket d'origine. À reconfirmer. |
| Q5 | Logiciels comptables à cibler en premier (BE : Winbooks, Octopus, Exact, Yuki, Horus… / FR : FEC, Sage, Cegid, Pennylane…) ? | Phase 3 | **Appliqué en phase 3 :** FEC (FR) et trois CSV génériques (journal des ventes, lignes, paiements) avec comptes paramétrables. Formats propres à Winbooks/Octopus/Yuki à ajouter à la demande. |
| Q6 | Nom commercial, logo, nom de domaine de démonstration | Mise en production | « Atelier ». |
| Q7 | Fournisseur SMS envisagé (pour plus tard) | — | — |
| Q8 | Branche par défaut du dépôt GitHub et visibilité (privé ?) | `install.sh` clone `main` ; un dépôt privé exige un jeton ou une clé de déploiement sur chaque serveur | `main`, à confirmer. |

## Phase 2 — Atelier (5 décembre 2026)
| # | Sujet | Décision |
|---|---|---|
| D20 | Numéro de ticket | `{magasin}-{année}-{n:5}` via la table `document_sequences` (verrou `FOR UPDATE`, sans trou). Réutilisée pour devis/factures. |
| D21 | Code de déverrouillage | Chiffré (cast `encrypted`, clé APP_KEY), caché des sérialisations, affiché seulement avec `devices.view_secret` et journalisé ; effacé automatiquement à la clôture. |
| D22 | Portail client | Lien secret de 48 caractères (QR du bon de dépôt), sans compte ; ne renvoie qu'une liste blanche de champs ; désactivable par l'option « portal ». |
| D23 | E-mails | Notifications en file d'attente avec des données simples (pas de modèle) ; respect de `accepts_email`. |
| D24 | Garantie | Démarre à la restitution (90 jours par défaut, réglable) ; un nouveau ticket sur le même appareil pendant la garantie est marqué « garantie ». |
| D25 | Relances | `tickets:send-reminders` chaque jour : paliers 30/60/90 jours après « prêt », puis abandon possible à 180 jours (réglable). |

## Phase 3 — Ventes (5 décembre 2026)
| # | Sujet | Décision |
|---|---|---|
| D26 | PDF | dompdf dans l'application (police DejaVu Sans) au lieu de Gotenberg : aucun service externe à installer. La facture émise est enregistrée une fois (`pdf_path`) et resservie telle quelle. |
| D27 | TVA | Taux fournis par le pack pays ; chaque ligne garde un instantané du taux. Saisie « TVA comprise » (particuliers) ou « hors TVA » (pros) ; TVA calculée et arrondie par taux (brick/math), écart d'arrondi reporté sur la plus grande ligne. Régime détecté : normal, franchise (magasin non assujetti), intra-UE (n° TVA d'un autre pays UE), export. |
| D28 | Factures figées | Émission = numéro sans trou `{magasin}-F{année}-{n:5}`, copie vendeur/acheteur/mentions, empreinte SHA-256 chaînée par magasin et par type (`sales:verify`). Triggers PostgreSQL : facture émise non supprimable, seuls les champs de suivi (paiements, rappels, envoi, PDF) restent modifiables ; lignes intouchables. |
| D29 | Notes de crédit | Même table (`type = credit_note`), séquence propre `{magasin}-NC{année}-{n:5}`, plafonnées au solde créditable de la facture d'origine ; « Annuler » une facture = note de crédit totale. |
| D30 | Acomptes | Facture d'acompte (pourcentage du devis, réparti par taux) ; la facture finale déduit les acomptes émis par des lignes négatives. |
| D31 | Paiements | Moyens de paiement et plafond d'espèces par pays ; un paiement ne dépasse jamais le solde ; QR de paiement EPC (SEPA) et communication structurée belge `+++xxx/xxxx/xxxxx+++`. |
| D32 | Devis en ligne | Lien secret ; acceptation avec nom, signature tactile et case à cocher (IP et date conservées), ou refus avec motif ; note automatique sur le ticket. Relance unique et expiration par `sales:send-reminders`. |
| D33 | Rappels de paiement | Paliers réglables (7/21/45 jours après l'échéance par défaut), quotidiens à 9 h 35, journalisés. |
| D34 | Prix d'achat | `cost_price` / `unit_cost` jamais sérialisés ; marge visible uniquement avec `products.view_cost` ; jamais sur le portail ni dans les PDF. |
