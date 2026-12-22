#!/bin/sh
set -e
# Siapkan cache konfigurasi & jalankan migrasi setiap container start
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force
exec "$@"
