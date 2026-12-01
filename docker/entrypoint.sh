#!/bin/sh
set -e
cd /var/www/html

mkdir -p var && chown -R www-data:www-data var

echo "==> Migrations"
php bin/console doctrine:migrations:migrate -n --allow-no-migration

# Données de démonstration : chargées une seule fois, sur une base vide.
if [ "$(php docker/count-users.php)" = "0" ]; then
    echo "==> Chargement des données de démonstration"
    php bin/console doctrine:fixtures:load -n
fi

chown -R www-data:www-data var
echo "==> Application prête : http://localhost:8080"
exec docker-php-entrypoint "$@"
