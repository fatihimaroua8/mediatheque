# Médiathèque : PFE Challenge EMC (sujet 4)

Application de gestion d'un réseau de deux médiathèques (catalogue, adhérents, prêts, réservations, pénalités), réalisée avec **Symfony 7.4** et **MySQL 8**.

## Niveaux atteints

| Niveau | État |
|---|---|
| 1. Modéliser | Fait : entités, migration, fixtures. Back-office : à faire |
| 2. Règles métier | Fait : `PretService` et 17 tests automatisés |
| 3. Produit | À faire |
| 4. API externe (Open Library) | À faire |
| 5. Docker et INSTALL.md | À faire |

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