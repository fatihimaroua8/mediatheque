# Installation

## Prérequis

- **Docker Desktop** (Windows/macOS) ou Docker Engine + plugin Compose (Linux), version 2 ou supérieure.
- Ports libres : **8080** (application) et **3307** (MySQL, facultatif).
- Une connexion Internet pour la première construction (téléchargement des dépendances).

## Installation en une commande

```bash
git clone <URL-du-dépôt> mediatheque
cd mediatheque
docker compose up --build
```

Au premier démarrage, le conteneur `app` attend MySQL, applique les migrations puis charge les données de
démonstration (une seule fois, uniquement sur une base vide). Quand le message `Application prête` s'affiche,
ouvrez **http://localhost:8080**. Le premier démarrage prend quelques minutes ; les suivants quelques secondes.

Pour lancer en arrière-plan : `docker compose up -d --build`.

## Comptes de démonstration

Mot de passe de tous les comptes : `password`

| Compte | Rôle | Accès |
|---|---|---|
| `admin@mediatheque.test` | administrateur | tout, dont sites et formules |
| `biblio@mediatheque.test` | bibliothécaire | comptoir, statistiques, back-office |
| `adherent1@mediatheque.test` | adhérent | espace adhérent, réservations |

## Lancer les tests

```bash
docker compose exec app php bin/console doctrine:database:create --env=test --if-not-exists
docker compose exec app php bin/console doctrine:migrations:migrate -n --env=test
docker compose exec app php bin/phpunit
```

## Installation sans Docker (développement)

Prérequis : PHP 8.2+ (extensions `intl`, `pdo_mysql`, `zip`), Composer 2, MySQL 8 ou Docker pour la seule base.

```bash
docker compose up -d db
composer install
cp .env.example .env.local        # puis adapter DATABASE_URL (port 3307 si MySQL vient de compose)
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:fixtures:load -n
php -S 127.0.0.1:8000 -t public
```

## Dépannage

| Problème | Solution |
|---|---|
| `port is already allocated` | Un autre programme utilise 8080 ou 3307. Changez la partie gauche du port dans `compose.yaml` (ex. `"8081:80"`). |
| Page d'erreur juste après le démarrage | L'application charge encore ses données : attendez `Application prête` dans `docker compose logs app`. |
| Je veux repartir d'une base vierge | `docker compose down -v` puis `docker compose up --build` (supprime la base et recharge la démonstration). |
| `exec ... entrypoint.sh: no such file` (Windows) | Fins de ligne CRLF dans `docker/entrypoint.sh`. Le Dockerfile les corrige ; si le problème persiste : `git config core.autocrlf false` puis recloner. |
| Échec de `composer install` ou `importmap:install` à la construction | Problème réseau ou proxy : relancez `docker compose build --no-cache`. |
| `Access denied for user 'app'` pour la base de test | La base existait avant l'ajout de `docker/mysql-init.sql` : `docker compose down -v` puis relancer. |
| Logs de l'application | `docker compose logs -f app` |
