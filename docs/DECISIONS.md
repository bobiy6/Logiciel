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

## Phase 4 — Stock et achats (5 décembre 2026)
| # | Sujet | Décision |
|---|---|---|
| D35 | Stock | Niveau par magasin et par article (`stock_levels` : quantité, réservé, seuil, quantité de commande, emplacement). Toute variation passe par un mouvement (`stock_movements`, ajout seul garanti par trigger) qui porte le solde après mouvement ; `stock:verify` recompare les niveaux au journal. Coût moyen pondéré recalculé à chaque entrée valorisée (réception, stock initial, rachat). Stock négatif autorisé (vente avant saisie) mais signalé en rouge. |
| D36 | Pièces de ticket | Ajoutée à un ticket : réservée si disponible, sinon « à commander ». Commander regroupe les pièces par fournisseur dans une commande brouillon ; à la réception, les pièces commandées sont réservées et le ticket peut passer automatiquement à un statut choisi (« pièces reçues »). Facture du ticket : les pièces deviennent des lignes ; la sortie de stock se fait à l'émission de la facture (ou à la restitution sans facture) ; ticket clôturé sans restitution = réservations libérées. |
| D37 | Commandes fournisseurs | Numéro sans trou `{magasin}-CF{année}-{n:5}` ; brouillon modifiable, puis envoyée (date prévue = délai du fournisseur), réceptions partielles multiples (bon de livraison, utilisateur, lignes reçues), annulation possible tant que rien n'est reçu. Suggestions : seuil + pièces attendues − disponible − déjà commandé, arrondi à la quantité de commande. |
| D38 | Ventes et stock | Couplage par événements : `InvoiceIssued` (sortie de stock, rachat marqué vendu), note de crédit (retour en stock), `TicketClosed` (consommation ou libération des pièces). Les factures d'acompte ne touchent pas au stock. Module Stock désactivable sans casser les ventes. |
| D39 | Rachats d'occasion | Registre par magasin, numéro sans trou `{magasin}-R{année}-{n:5}` (registre des achats de biens d'occasion en Belgique, livre de police en France — libellés et pièces d'identité fournis par le pack pays). Vendeur identifié, n° de pièce chiffré et masqué (consultation journalisée, droit `buybacks.view_identity`), signature obligatoire, photo de la pièce facultative (disque privé). Trigger : aucune suppression, seuls les champs de suivi (vente, notes) modifiables. Alerte si le même IMEI / n° de série a déjà été racheté. Plafond d'espèces du pays appliqué. |
| D40 | TVA sur la marge | L'appareil racheté devient un article unique (`OCC-…`, `vat_scheme = margin`, coût = prix payé). Sur facture : TVA = marge positive × taux / (100 + taux), non détaillée (« Marge » dans la colonne TVA, mention légale du pays : art. 58 § 4 CTVA / art. 297 A CGI) ; l'export comptable isole ces bases (« régime de la marge »). |
| D41 | Étiquettes | Code 128 généré dans le navigateur (JsBarcode) : articles (code-barres, sinon référence), appareils d'occasion, tickets. Formats rouleau 62 × 29 mm, 57 × 32 mm et planche A4 de 24 ; prix affiché en option. |
| D42 | Import du stock | CSV (Excel, `;` ou `,`, UTF-8 ou Windows-1252), colonnes reconnues par leur titre, aperçu avant import ; un article existant (référence ou code-barres) est mis à jour et la quantité indiquée devient le stock du magasin (écart tracé en correction). |

## Phase 5 — Caisse, points, contrats, relation client (5 décembre 2026)
| # | Sujet | Décision |
|---|---|---|
| D43 | Points de fidélité | Solde = somme d'un journal en ajout seul (`point_transactions`, `points:verify`). Packs = articles du catalogue avec « points crédités » ; crédit à l'émission de la facture ou à la vente en caisse, retrait sur note de crédit / remboursement. Paiement en points (mixte avec euros autorisé) limité aux lignes « payables en points ». Valeur du point et expiration (FIFO) réglables. Ajustement manuel : manager, motif obligatoire, audité. **À valider par le comptable** : packs traités comme bons à usages multiples (taux zéro à la vente, TVA due à l'utilisation). |
| D44 | Contrats | Numéro sans trou `{magasin}-CT{année}-{n:5}`, durée, prix TTC, reconduction tacite avec préavis, heures incluses. Temps imputé automatiquement à la clôture d'un ticket rattaché (chronomètre) ou à la main. `contracts:process` (07 h 10) : alerte avant échéance, reconduction avec facture brouillon, expiration. PDF et page portail `/suivi/contrat/{token}` sans notes internes. |
| D45 | Caisse | Caisses par magasin, session avec fond de caisse, ventes figées (triggers) chaînées par hash, numéro sans trou `{magasin}-T{année}-{n:6}`, lignes et mouvements d'espèces en ajout seul. Ticket ou facture au choix (facture si client professionnel). Remboursement partiel par vente de type « refund » liée à l'original. Rapport X à tout moment, Z figé à la clôture (n° `{magasin}-Z{année}-{n:5}`, grand total perpétuel, hash). Duplicata compté et marqué. Archive CSV signée SHA-256. `pos:verify`. |
| D46 | Conformité caisse | Belgique : pas de caisse enregistreuse certifiée (SCE) imposée hors horeca — mentions du pack pays sur le ticket. France : principes ISCA (inaltérabilité, sécurisation, conservation, archivage) implémentés, mais **pas de certification NF525 ni d'attestation éditeur** : à obtenir avant toute vente en France (organisme certificateur). |
| D47 | SMS / WhatsApp | Passerelle configurable (journal pour test, Twilio). Jeton chiffré (`Crypt`, APP_KEY), jamais renvoyé à l'écran ni dans l'audit. Envoi uniquement si le client a accepté les SMS ; numéros normalisés E.164 via l'indicatif du pack pays ; envoi en file après commit. SMS de statut configurable par statut d'atelier, avec variables. |
| D48 | Avis Google | Lien d'avis par magasin. Demande programmée après le retrait (délai réglable), uniquement si le client a accepté d'être contacté (RGPD), au plus une fois par intervalle (180 jours par défaut). `reviews:send` toutes les 15 min. |
| D49 | Rendez-vous | Réglages par magasin : plages par jour, durée et capacité d'un créneau, délai minimum, horizon, motifs. Page publique `/rdv/{clé}` (clé aléatoire, pas l'id), réservations sérialisées par verrou consultatif PostgreSQL, champ piège à robots, limitation de débit. Confirmation e-mail avec lien d'annulation, rappel la veille (e-mail + SMS si accepté) par `appointments:remind`. L'équipe peut placer un rendez-vous hors créneau et le convertir en ticket. |
| D50 | Vérification des chaînes | `sales:verify` et `pos:verify` parcourent les documents par année et numéro de séquence (ordre réel d'émission), et non par horodatage, pour ne pas dépendre de l'horloge. |

## Interface — thèmes et tableau de bord (7 décembre 2026)
| # | Sujet | Décision |
|---|---|---|
| D51 | Thèmes de couleur | Choix personnel dans « Mon compte » (`users.theme` : `light`, `anthracite`, `night`), appliqué par `<html data-theme>` côté serveur (pas de flash) et à chaque navigation Inertia. Les thèmes sombres redéfinissent les variables de couleur de Tailwind (échelle slate inversée, teintes claires rendues translucides, teintes foncées éclaircies pour le texte) au lieu de dupliquer les classes `dark:` dans chaque écran. Le portail client, les écrans de connexion, les impressions et les zones de signature (`.paper`) restent clairs. Le thème n'est pas journalisé (purement visuel) ; le changement de mot de passe l'est (`account.password_changed`). |
| D52 | Tableau de bord à tuiles | Six tuiles d'actions (nouveau ticket, encaisser, retrait client, rendez-vous, recherche, stock) aux couleurs fixes dans les trois thèmes, affichées selon les droits et modules actifs ; colonnes « Prêts à récupérer » (bouton « Remettre au client » qui ouvre directement la restitution signée), « En atelier » et « Aujourd'hui » (rendez-vous). |
