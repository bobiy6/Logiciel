# Atelier — logiciel de gestion pour magasins de réparation informatique

Application web (Belgique et France) : clients, tickets de réparation, devis, factures, stock,
achats, points, contrats, caisse et portail client. Fonctionne installée chez un seul magasin
ou en hébergement SaaS multi-organisations (même code).

> **État : phases 1 (socle), 2 (atelier), 3 (ventes), 4 (stock et achats) et 5 (caisse et relation client) terminées.** Organisations, magasins, utilisateurs,
> grades et permissions, journal d'audit, installation automatique, CI ; clients, appareils,
> tickets de réparation, bon de dépôt avec QR, portail de suivi client, e-mails automatiques,
> signatures, photos, garantie, temps passé, relances, import CSV ; catalogue, grille de tarifs,
> devis signés en ligne, factures figées et numérotées sans trou, notes de crédit, acomptes,
> paiements, rappels, PDF avec QR de paiement, exports comptables (FEC, CSV) ; stock par magasin,
> pièces réservées par ticket, fournisseurs et commandes, rachats d'occasion avec TVA sur la marge,
> étiquettes code-barres, import du stock ; caisse (douchette, ticket ou facture, rapports X/Z),
> points de fidélité, contrats de maintenance, SMS/WhatsApp, demandes d'avis Google, rendez-vous en ligne. Voir la
> [feuille de route](docs/ARCHITECTURE.md#feuille-de-route).

Documentation : [cahier des charges](docs/CAHIER_DES_CHARGES.md) ·
[architecture](docs/ARCHITECTURE.md) · [décisions et questions ouvertes](docs/DECISIONS.md).

---

## 1. Installation sur un serveur (production)

Prérequis : un serveur **Debian 12+ ou Ubuntu 22.04+**, 2 Go de RAM, 10 Go de disque, accès root.
Pour un certificat HTTPS valide, le nom de domaine doit pointer vers le serveur (ports 80 et 443 ouverts).

### Installation interactive

```bash
git clone https://github.com/bobiy6/Logiciel.git /opt/atelier
```

```bash
sudo /opt/atelier/install.sh
```

Déjà connecté en `root` (conteneur, VPS sans `sudo`) : lancez simplement `/opt/atelier/install.sh`.
Tant que la branche de travail n'est pas fusionnée, clonez-la explicitement :
`git clone --branch claude/adoring-galileo-krro87 https://github.com/bobiy6/Logiciel.git /opt/atelier`.

Le script :
1. vérifie le système et installe ce qui manque (Docker, Git…) ;
2. pose uniquement les questions nécessaires, avec une valeur par défaut (pays, magasin, domaine,
   compte manager, SMTP, options) ;
3. génère les secrets, construit l'image, crée la base, lance les migrations, crée l'organisation,
   le magasin et le compte manager, obtient le certificat HTTPS, envoie un e-mail de test ;
4. affiche l'adresse du logiciel et les identifiants du manager.

Ports déjà occupés : si Apache, Nginx ou un autre serveur web écoute déjà sur le port 80 ou 443, le script le
signale et propose de l'arrêter (recommandé : le certificat HTTPS automatique a besoin des ports 80 et 443) ou
d'utiliser d'autres ports (8080 / 8443 par défaut). Conteneur Proxmox (LXC) : activez « Nesting » et « keyctl »
dans Options › Features, sinon Docker ne peut pas démarrer — le script le détecte et l'indique.

### Installation sans question

```bash
cp /opt/atelier/install.conf.example /opt/atelier/install.conf
```

Remplissez `install.conf`, puis :

```bash
sudo /opt/atelier/install.sh --config /opt/atelier/install.conf
```

Le script peut être **relancé sans risque** : les secrets existants sont conservés, les migrations
et les données de départ ne sont appliquées qu'une fois.

### Exploitation

| Action | Commande |
|---|---|
| Mise à jour (sauvegarde automatique avant) | `sudo /opt/atelier/scripts/manage.sh update` |
| Sauvegarde (base + fichiers + `.env`) | `sudo /opt/atelier/scripts/manage.sh backup` |
| Restauration | `sudo /opt/atelier/scripts/manage.sh restore backups/atelier-AAAAMMJJ-HHMMSS.tar.gz` |
| État des services | `sudo /opt/atelier/scripts/manage.sh status` |
| Journaux | `sudo /opt/atelier/scripts/manage.sh logs app` |
| Vérifier l'intégrité du journal d'audit | `sudo /opt/atelier/scripts/manage.sh artisan audit:verify` |
| Vérifier l'intégrité des factures | `sudo /opt/atelier/scripts/manage.sh artisan sales:verify` |
| Vérifier le stock (niveaux = journal des mouvements) | `sudo /opt/atelier/scripts/manage.sh artisan stock:verify` |
| Vérifier la caisse (tickets et clôtures Z chaînés) | `sudo /opt/atelier/scripts/manage.sh artisan pos:verify` |
| Vérifier les soldes de points | `sudo /opt/atelier/scripts/manage.sh artisan points:verify` |

Les sauvegardes contiennent la clé de chiffrement (`APP_KEY`) : copiez-les hors du serveur et
protégez-les. Le tableau de bord des files d'attente (Horizon) est sur `/horizon` (managers uniquement).

Les SMS ne partent réellement qu'avec un fournisseur configuré (Paramètres › SMS et avis) ; le jeton est
chiffré en base, il ne se met jamais dans `.env` ni dans Git. Caisse en France : la certification NF525 n'est pas
encore obtenue (voir D46 dans `docs/DECISIONS.md`).

---

## 2. Développement local

Prérequis : PHP 8.3 (extensions pdo_pgsql, redis, intl), Composer, Node 22, PostgreSQL 16, Redis.

```bash
composer install
```

```bash
npm ci
```

```bash
cp .env.example .env
```

Renseignez `DB_PASSWORD` dans `.env`, créez les bases `atelier` et `atelier_test`, puis :

```bash
php artisan key:generate
```

```bash
php artisan migrate --seed
```

```bash
composer run dev
```

Comptes de démonstration (mot de passe `password`, **développement uniquement**) :

| Compte | Grade | Organisation |
|---|---|---|
| manager@demo.test | Manager | Demo Bruxelles (BE) |
| compta@demo.test | Comptabilité | Demo Bruxelles (BE) |
| tech@demo.test | Technicien | Demo Bruxelles (BE) |
| vente@demo.test | Vendeur / accueil | Demo Bruxelles (BE) |
| manager-fr@demo.test | Manager | Demo Paris (FR) |

### Tests

Les tests tournent sur **PostgreSQL** (base `atelier_test`) car ils vérifient des règles garanties
par la base (journal en ajout seul, contraintes).

```bash
php artisan test
```

```bash
vendor/bin/pint
```

La CI GitHub Actions (`.github/workflows/ci.yml`) lance à chaque envoi : Pest, Pint, ShellCheck,
construction de l'image Docker et démarrage de l'application.

---

## 3. Architecture en bref

- **Laravel 13**, **Vue 3 + Inertia + Tailwind CSS**, **PostgreSQL**, **Redis + Horizon**,
  **FrankenPHP (Caddy)** pour le HTTPS automatique, Docker Compose.
- Un dossier par module dans `app/Modules/` (le noyau : `app/Modules/Core`).
- **Séparation des données** : chaque table métier porte `organization_id` ; un filtre automatique
  « fail-closed » empêche toute lecture d'une autre organisation (tests dédiés).
- **Permissions** : droits fins `module.action` (voir, créer, modifier, supprimer, exporter…),
  regroupés en grades modifiables par le manager. Protections anti-escalade : on ne peut pas
  accorder un droit qu'on n'a pas, le grade Manager est protégé, il reste toujours un manager actif.
- **Journal d'audit** non modifiable : trigger PostgreSQL + chaînage des entrées par hash.
- **Packs pays** (`app/Modules/Core/Countries`) : BCE / SIREN-SIRET, TVA, taux par défaut ;
  ajouter un pays = ajouter un pack.

Voir [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) et [docs/DECISIONS.md](docs/DECISIONS.md).

## Sécurité

- Aucun secret dans le dépôt : `.env` et `install.conf` sont ignorés par Git.
- Mots de passe : 10 caractères minimum (lettres + chiffres), connexion limitée à 5 essais/minute.
- Cookies de session chiffrés et `Secure` en production, en-têtes de sécurité HTTP (HSTS…).
- Signaler une faille : contacter le mainteneur du dépôt en privé.
