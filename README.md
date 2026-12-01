# Médiathèque : PFE Challenge EMC (sujet 4)

Application de gestion d'un réseau de deux médiathèques (catalogue, adhérents, prêts, réservations, pénalités), réalisée avec **Symfony 7.4** et **MySQL 8**.

## Niveaux atteints

| Niveau | État |
|---|---|
| 1. Modéliser | Fait : entités, migration, fixtures, back-office EasyAdmin (`/admin`) |
| 2. Règles métier | Fait : `PretService` et tests automatisés |
| 3. Produit | Fait : comptes et rôles, catalogue public avec recherche, espace adhérent, comptoir bibliothécaire, statistiques |
| 4. API externe (Open Library) | Fait : import par ISBN à l'unité et par lot (`/biblio/import`), tests avec réponses simulées |
| 5. Docker et INSTALL.md | Fait (à valider sur machine propre) : `docker compose up --build`, voir `INSTALL.md` |

## Lancer le projet (développement)

```bash
docker compose up -d db
composer install
cp .env.example .env.local   # puis adapter DATABASE_URL
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:fixtures:load -n
symfony server:start          # ou: php -S 127.0.0.1:8000 -t public
```

## Tests

```bash
php bin/phpunit
```

## Documentation

- `docs/MODELE.md` : modèle de données et choix de conception
- `docs/DECISIONS.md` : journal des décisions et réponses aux « questions à trancher »

## Comptes de démonstration

Mot de passe : `password`

- `admin@mediatheque.test`
- `biblio@mediatheque.test`
- `adherent1@mediatheque.test`

## Écrans principaux

| URL | Accès | Contenu |
|---|---|---|
| `/catalogue` | public | recherche (titre, auteur, ISBN, éditeur), filtre par support |
| `/mon-espace` | adhérent | prêts en cours, prolongation, réservations, pénalités, historique |
| `/biblio` | bibliothécaire | prêt, retour, transferts, retards, expiration des réservations |
| `/stats` | bibliothécaire | rotation, plus empruntés, jamais empruntés |
| `/biblio/import` | bibliothécaire | création de fiches à partir d'ISBN (Open Library), unitaire ou par lot |
| `/admin` | bibliothécaire (Sites et Formules : administrateur) | back-office du catalogue et des adhérents |