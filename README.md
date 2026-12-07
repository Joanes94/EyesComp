# EyesComp

**EyesComp** est une application web SaaS multi-entreprises et multi-boutiques dédiée à la gestion commerciale, au point de vente (POS), au suivi des stocks et à la maîtrise des crédits clients pour les commerces, quincailleries, boutiques et dépôts (monnaie en **FCFA**).

---

## Stack technique

- **Backend** : PHP `^8.3`, Laravel `^13.17`, Laravel Sanctum `^4.0`, Spatie Laravel Permission `^8.3`, Spatie Laravel Activitylog `^4.12`
- **Frontend** : Vue 3 (`^3.5`), Vue Router (`^5.4`), Pinia (`^4.1`), Tailwind CSS (`^4.0`), Axios (`^1.21`), Vite (`^8.0`)
- **Tests & Qualité** : PHPUnit (`^12.5`), Laravel Pint (`^1.27`)

---

## Fonctionnalités principales

### 1. Multi-entreprises, multi-boutiques & équipe (`/team`, `/login`, `/register`)
- Inscription du propriétaire avec création automatique de son entreprise (*tenant*) et de sa première boutique.
- Gestion des boutiques (`stores`) et bascule rapide de la boutique active (`stores/{store}/switch`).
- Gestion des employés (`owner`, `manager`, `cashier`, `stock_keeper`) avec permissions granulaires (`RolesAndPermissionsSeeder`).
- Connexion par e-mail/téléphone + mot de passe ou connexion rapide par **code PIN** (4 à 6 chiffres) depuis l'écran de connexion.

### 2. Tableau de bord KPI Propriétaire (`/dashboard`)
- Matrice comparative multi-périodes : **Journalier, Hebdomadaire, Mensuel, Annuel et Global**.
- Indicateurs clés : chiffre d'affaires, nombre de ventes, panier moyen, marge brute et estimation nette (masquées pour les caissiers).
- Graphique d'évolution, répartition par mode de paiement, valorisation du stock et alertes (ruptures / top clients débiteurs).

### 3. Catalogue & Gestion de Stock (`/products`, `/stock`, `/inventories`)
- Catégories hiérarchiques et catalogue produits (SKU, code-barres, unité de base, prix par boutique, photo, archivage/restauration).
- Suivi strict des mouvements de stock (`StockService`) : entrées, sorties, ventes, annulations, ajustements motivés et alertes de seuil bas.
- Inventaires physiques : création de sessions, saisie des quantités comptées, calcul automatique des écarts et validation.

### 4. Caisse POS & Historique des sessions de caisse (`/pos`, `/cash-sessions`)
- Ouverture et clôture de caisse avec suivi du fond de caisse, des entrées/sorties d'espèces et du calcul d'écart.
- Encaissement rapide : recherche produit et recherche client, édition directe des quantités, calcul automatique du rendu monnaie en **FCFA entiers**.
- Modes de paiement supportés : Espèces, Mobile Money (MTN / Moov / Wave / Celtiis) et Vente à crédit.
- Impression de tickets, consultation de l'historique complet des sessions de caisse, et annulation/retour de vente avec réversion automatique du stock, de la caisse et de la dette client.

### 5. Clients, Crédits & Import Excel (`/customers`)
- Fiches clients avec plafond de crédit, encours de dette, tri alphabétique et filtres.
- Remboursement de dette avec imputation automatique **FIFO** (des ventes les plus anciennes aux plus récentes), journalisation en caisse ouverte et reçu imprimable.
- Téléchargement du modèle et import groupé de clients via fichier `.xlsx` / `.csv`.

### 6. Fournisseurs & Achats (`/purchases`)
- Répertoire des fournisseurs et suivi des dettes fournisseurs.
- Création et réception de bons d'achat (partielles ou complètes) avec mise à jour automatique du stock et recalcul du **CMUP** (Coût Moyen Unitaire Pondéré).

---

## Architecture du projet

```text
app/
├── Http/
│   ├── Controllers/Api/   # Contrôleurs REST API (/api/*)
│   └── Requests/          # Validation FormRequest par domaine
├── Models/                # Modèles Eloquent & scope multi-tenant
└── Services/              # Logique métier (Dashboard, POS, Stock, CMUP, Dettes FIFO, Import)
database/
├── migrations/            # Schéma relationnel multi-tenant
└── seeders/               # Rôles/permissions & catalogue de démonstration
resources/
└── js/
    ├── api.js             # Client Axios & intercepteurs Sanctum
    ├── router/            # Routes SPA Vue Router
    ├── stores/            # Stores Pinia (authentification & contexte boutique)
    ├── layouts/           # AppLayout.vue
    └── views/             # Vues métier (Dashboard, POS, Caisses, Stock, Clients, Achats, Équipe)
routes/
└── api.php                # Définition complète des endpoints API
tests/
└── Feature/               # Tests d'intégration PHPUnit par module
```

---

## Installation locale

### Prérequis
- PHP `>= 8.3`
- Composer
- Node.js & npm
- Base de données SQLite ou MySQL

### Étapes

```bash
# 1. Installer les dépendances PHP et Node.js
composer install
npm install

# 2. Configurer l'environnement
cp .env.example .env
php artisan key:generate
```

Configurer la base de données dans `.env` (SQLite par défaut ou MySQL), puis exécuter les migrations et les seeders :

```bash
php artisan migrate --seed
```

*(Optionnel)* Pour charger le catalogue de démonstration sur la boutique existante :

```bash
php artisan db:seed --class=QuincaillerieSteTriniteCatalogSeeder
```

Compiler les assets frontend ou lancer le serveur de développement :

```bash
# Développement
npm run dev
php artisan serve

# Production
npm run build
```

---

## Tests & Qualité du code

Lancer la suite de tests PHPUnit :

```bash
php artisan test --compact
```

Formater le code PHP avec Laravel Pint :

```bash
vendor/bin/pint
```
