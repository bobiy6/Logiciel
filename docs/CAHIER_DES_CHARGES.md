# Logiciel de gestion pour magasins de réparation informatique — Cahier des charges

## Rôle et objectif
Tu es un architecte logiciel et développeur full-stack senior. Tu vas concevoir et développer une application web SaaS complète de gestion pour magasins de réparation informatique. Elle couvre tout : clients, tickets de réparation, devis, factures, produits, contrats, pièces, commandes fournisseurs, stocks, et un portail client avec suivi en temps réel et e-mails automatiques.
Travaille par étapes et demande ma validation à chaque phase.

## Utilisateurs et rôles
- Manager : accès à 100 % du logiciel. Il peut créer, modifier et supprimer des produits, des utilisateurs et des clients, ajouter ou retirer des points sur les comptes, et gérer tous les paramètres.
- Comptabilité : accès aux factures, avoirs, paiements, exports comptables, rapports financiers et TVA. Pas d'accès à la configuration technique.
- Technicien : gestion des tickets, diagnostic, pièces utilisées, temps passé, notes internes.
- Vendeur / accueil : clients, devis, ventes en caisse, encaissements.
- Client : accès au portail client uniquement, avec une vue limitée.

Le système de permissions doit être granulaire : chaque grade est un ensemble de droits fins (voir, créer, modifier, supprimer, exporter) par module. Le manager peut créer de nouveaux grades et les ajuster. Toute action sensible (suppression, modification de points, annulation de facture) est tracée dans un journal d'audit non modifiable.

## Module Clients (CRM)
- Fiches clients particuliers et professionnels (coordonnées, numéro de TVA, adresse de facturation et de livraison).
- Historique complet : tickets, devis, factures, contrats, appareils.
- Parc d'appareils par client (type, marque, modèle, numéro de série, mot de passe éventuel stocké de façon chiffrée).
- À la création d'un client, génération automatique d'un compte portail et envoi d'un e-mail d'invitation avec lien sécurisé pour définir son mot de passe.

## Module Tickets de réparation
- Création d'un ticket : client, appareil, problème décrit, accessoires déposés, état visuel, photos, priorité, technicien assigné.
- Statuts configurables, par exemple : reçu, en diagnostic, devis envoyé, en attente d'accord client, en attente de pièces, en réparation, terminé, prêt à récupérer, restitué, clôturé.
- Journal chronologique de chaque action (qui, quand, quoi).
- Deux niveaux d'information : notes internes (invisibles pour le client) et messages publics (visibles sur le portail).
- Fil de discussion client–magasin dans le ticket, synchronisé avec les e-mails (réponse par e-mail ajoutée au ticket).
- Pièces et main-d'œuvre ajoutées au ticket, qui alimentent directement le devis ou la facture.
- Impression d'un bon de dépôt avec QR code renvoyant au suivi en ligne.

## Portail client
- Connexion sécurisée, réinitialisation de mot de passe.
- Liste de ses tickets avec statut en temps réel et barre de progression.
- Visibilité limitée : uniquement les informations et messages marqués publics, jamais les notes internes ni les coûts d'achat.
- Validation ou refus d'un devis en ligne, avec signature électronique simple.
- Réponse aux demandes d'informations du magasin, envoi de fichiers.
- Téléchargement de ses factures, devis et contrats en PDF.
- Consultation de ses contrats, appareils, solde et historique de points.

## E-mails et notifications automatiques
E-mails déclenchés automatiquement, avec modèles personnalisables par le manager (variables dynamiques comme le nom du client, le numéro de ticket, le lien de suivi) :
- Création du compte client.
- Ticket créé / appareil reçu.
- Changement de statut.
- Devis disponible, rappel si non validé.
- Demande d'information au client.
- Pièce commandée, pièce reçue.
- Réparation terminée, appareil prêt à récupérer.
- Facture émise, rappel de paiement.
- Contrat bientôt expiré.
Prévoir un historique des e-mails envoyés par ticket et par client, et une option SMS pour plus tard.

## Devis et factures
- Deux types de clients à l'encodage : particulier (nom, prénom, adresse, contact) et professionnel (raison sociale, forme juridique, numéro d'entreprise, numéro de TVA vérifié via VIES, adresse du siège, contact de facturation).
- Factures conformes aux règles légales, avec toutes les mentions obligatoires : identité complète du vendeur et du client, numéros de TVA, date d'émission, date de prestation, numéro unique et séquentiel, détail des lignes, taux et montants de TVA, total HTVA et TVAC, conditions et échéance de paiement, mentions spéciales (autoliquidation, exonération).
- Données structurées pour être reprises directement en comptabilité : exports vers les logiciels comptables courants, et facturation électronique selon le pays du magasin.
- Création de devis depuis un ticket ou indépendamment, conversion en facture en un clic.
- TVA à taux multiples, remises, acomptes, factures partielles.
- Factures non modifiables après émission : toute correction passe par une note de crédit.
- Statut de paiement, paiements partiels, moyens de paiement multiples, rappels automatiques.
- Génération PDF avec logo et mentions légales configurables.

## Produits, services et contrats
- Catalogue de produits et de services (main-d'œuvre, forfaits).
- Vente de produits en caisse ou via facture.
- Contrats de maintenance ou d'assistance : durée, prix, renouvellement automatique, heures incluses, suivi de consommation, alertes d'échéance.

## Système de points
- Chaque compte client possède un solde de points, avec 1 point = 1 euro (valeur configurable).
- Vente de packs de points (par exemple 400 points = 400 euros), avec une facture conforme à la vente.
- Déduction de points lors de l'utilisation de services spécifiques, définis par le manager comme payables en points.
- Historique complet des mouvements de points : achat, consommation, ajustement manuel, expiration éventuelle.
- Seul le manager peut ajouter ou retirer des points manuellement, avec un motif obligatoire.

## Caisse (point de vente)
- Ventes au comptoir : recherche rapide de produits, lecture de code-barres, paiement espèces, carte ou points.
- Ouverture et clôture de caisse, fond de caisse, rapport de fin de journée.
- Ticket de caisse ou facture au choix, mise à jour immédiate du stock.
- Plusieurs postes de caisse et plusieurs magasins.

## Multi-pays : Belgique et France
Le pays est choisi à la création du magasin et active automatiquement les règles, mentions et modules propres à ce pays. Le code doit permettre d'ajouter un autre pays plus tard sans tout réécrire.
- Belgique : numéro d'entreprise BCE, TVA belge, facturation électronique B2B via le réseau Peppol (format UBL), mentions légales belges.
- France : SIREN/SIRET, code APE, TVA française, mentions obligatoires françaises (pénalités de retard, indemnité forfaitaire de recouvrement), facturation électronique selon la réforme française (formats Factur-X, UBL ou CII, via une plateforme agréée), caisse conforme aux exigences anti-fraude TVA (type NF525 : inaltérabilité, sécurisation, conservation, archivage).
- Taux de TVA, modèles de documents, langue, format des numéros et exports comptables adaptés au pays.
- Options activables ou désactivables par le manager (modules, moyens de paiement, points, contrats, etc.).
- Avant de coder ces parties, vérifie les règles légales en vigueur et signale-moi tout point à valider avec un comptable.

## Pièces, stocks et commandes
- Pièces : référence, fournisseur, prix d'achat, prix de vente, emplacement.
- Stock en temps réel, mouvements tracés (entrée, sortie, réservation pour un ticket).
- Seuils d'alerte de stock bas.
- Commandes fournisseurs : création, suivi, réception partielle ou totale, mise à jour automatique du stock et des tickets en attente de pièces.
- Fiches fournisseurs.

## Tableau de bord et rapports
- Vue d'ensemble : tickets ouverts par statut, retards, chiffre d'affaires, factures impayées, stock bas.
- Statistiques par technicien, par type de réparation, par période.

## Exigences techniques
- Architecture multi-magasins (multi-tenant) pour une évolution SaaS.
- Sécurité : séparation stricte des données, chiffrement des données sensibles, protection contre les failles courantes, conformité RGPD.
- Interface responsive, claire et rapide, utilisable sur tablette à l'atelier.
- File d'attente pour l'envoi des e-mails, journalisation des erreurs.
- Tests automatisés sur les parties critiques (facturation, permissions, stock).
- Code propre, documenté, avec un README.

## GitHub et installation automatique
- Code poussé sur GitHub au fur et à mesure : un commit clair par étape, README à jour.
- Aucun secret (mot de passe, clé API, jeton) dans le dépôt : fichier d'environnement exclu de Git, avec un fichier d'exemple.
- Intégration continue (GitHub Actions) qui lance les tests à chaque envoi.

Script d'installation 100 % automatique, lancé en une seule commande sur un serveur vierge :
1. Il vérifie le système et installe tout ce qui manque (Docker, etc.).
2. Il pose uniquement les questions nécessaires, avec une valeur par défaut : pays (Belgique ou France), nom et coordonnées du magasin, nom de domaine, compte manager, serveur e-mail (SMTP), options à activer.
3. Il fait tout seul : récupération du code, configuration, création de la base, migrations, données de départ, certificat HTTPS, e-mail de test, démarrage des services.
4. Il affiche à la fin l'adresse du logiciel et les identifiants du manager.
Il doit aussi tourner sans question à partir d'un fichier de configuration, pouvoir être relancé sans rien casser, et fournir une commande de mise à jour et une commande de sauvegarde et restauration.

## Ajouts demandés le 5 décembre 2026
Fonctions ajoutées au cahier des charges après la phase 1 (la phase de réalisation est indiquée entre crochets).

### Atelier
- **Code ou schéma de déverrouillage** de l'appareil : saisi au dépôt, stocké chiffré, visible seulement avec un droit dédié (chaque consultation est journalisée), effacé automatiquement à la clôture du ticket. [Phase 2]
- **Checklist d'entrée** paramétrable par type d'appareil (écran fissuré, rayures, boutons, batterie gonflée, accessoires laissés…) et **photos** prises à la tablette ou au téléphone au dépôt, jointes au ticket et au bon de dépôt. [Phase 2]
- **Signature du client sur tablette** au dépôt (acceptation des conditions et de l'état constaté) et à la restitution. [Phase 2]
- **Garantie de réparation** : durée paramétrable par type de réparation ; un appareil qui revient pendant la garantie est signalé automatiquement « sous garantie » et lié au ticket d'origine. [Phase 2]
- **Temps passé** par technicien sur chaque ticket (minuteur démarrer / pause / arrêter, saisie manuelle possible). [Phase 2]
- **Recherche par numéro de série ou IMEI** donnant tout l'historique de l'appareil. [Phase 2]

### Communication
- **SMS et WhatsApp** « votre appareil est prêt » (et autres changements de statut), en plus de l'e-mail, via un fournisseur configurable. [Phase 2 pour l'e-mail, SMS/WhatsApp en option phase 5]
- **Demande d'avis Google** envoyée automatiquement après la restitution (lien paramétrable par magasin, seulement si le client a accepté d'être contacté). [Phase 5]
- **Prise de rendez-vous en ligne** depuis le portail ou le site du magasin (créneaux par magasin, confirmation et rappel). [Phase 5]
- **Relance des appareils non récupérés** après 30, 60 et 90 jours (délais paramétrables), avec mention des conditions d'abandon. [Phase 2]

### Commerce
- **Rachat et revente d'occasion** : fiche de rachat (identité du vendeur, pièce d'identité, numéro de série/IMEI, prix, signature), registre de police, revente avec **régime de TVA sur la marge** (Belgique et France). [Phase 4, règles validées par un comptable en phase 6]
- **Étiquettes code-barres** pour les pièces, les appareils en stock et les tickets (impression sur imprimante d'étiquettes). [Phase 4]
- **Alerte de stock bas** (déjà prévue) avec suggestion de commande fournisseur. [Phase 4]
- **Grille de tarifs par modèle** (ex. « écran iPhone 13 = 129 € ») : devis en un clic depuis le ticket, pièces associées réservées automatiquement. [Phase 3]

### Gestion
- **Objectifs et commissions** des vendeurs et techniciens (par chiffre d'affaires, marge ou nombre de réparations, par période). [Phase 6]
- **Utilisation sur téléphone** pour les techniciens (interface adaptée, photo directe depuis l'appareil) ; application installable (PWA). [Phase 2 puis au fil des phases]
- **Import depuis l'ancien logiciel** : clients et appareils (CSV / Excel) avec aperçu, détection des doublons et rapport d'erreurs ; puis pièces et fournisseurs. [Phase 2 pour les clients, phase 4 pour le stock]
