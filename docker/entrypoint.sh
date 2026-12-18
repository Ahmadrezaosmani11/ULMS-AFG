
#!/bin/sh
set -eu

PORT="${PORT:-10000}"

mkdir -p /var/www/html/storage/logs
chown -R www-data:www-data /var/www/html/storage

sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf

sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" \
    /etc/apache2/sites-available/000-default.conf

exec apache2-foreground