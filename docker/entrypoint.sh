#!/usr/bin/env bash
set -e

PORT="${PORT:-80}"
sed -i "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/:80>/:${PORT}>/" /etc/apache2/sites-available/000-default.conf

mkdir -p /tmp/views /tmp/storage/logs

if [ "${DB_CONNECTION}" = "sqlite" ]; then
  DB_PATH="${DB_DATABASE:-/tmp/database.sqlite}"
  mkdir -p "$(dirname "$DB_PATH")"
  touch "$DB_PATH"
fi

php artisan package:discover --ansi
php artisan migrate --force
php artisan db:seed --force

chmod -R 777 /tmp/views /tmp/storage || true
chmod 666 /tmp/*.php /tmp/database.sqlite 2>/dev/null || true
chown -R www-data:www-data /tmp/views /tmp/storage /tmp/database.sqlite /tmp/*.php 2>/dev/null || true

exec apache2-foreground
