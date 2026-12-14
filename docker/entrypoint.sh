#!/bin/sh
set -e

# Tunggu koneksi database MySQL siap saat container baru menyala
if [ -n "$DB_HOST" ] && [ "$DB_CONNECTION" = "mysql" ]; then
    echo "Menunggu koneksi MySQL di ${DB_HOST}:${DB_PORT:-3306}..."
    i=0
    until php -r "exit(@fsockopen(getenv('DB_HOST'), (int) (getenv('DB_PORT') ?: 3306)) ? 0 : 1);" 2>/dev/null; do
        i=$((i + 1))
        if [ "$i" -ge 30 ]; then
            echo "MySQL tidak merespons setelah 60 detik."
            exit 1
        fi
        sleep 2
    done
fi

# Pastikan direktori writable Laravel tersedia (termasuk saat volume storage/app baru dibuat)
mkdir -p \
    /var/www/html/storage/app/public \
    /var/www/html/storage/app/private \
    /var/www/html/storage/app/temp \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache

# Buat symlink storage jika belum ada
if [ ! -L /var/www/html/public/storage ]; then
    php artisan storage:link
fi

# Migrasi database otomatis pada setiap restart image baru
php artisan migrate --force

# Optimasi konfigurasi, route, dan view
php artisan optimize:clear
php artisan optimize

# Pastikan kepemilikan direktori writable tetap milik www-data
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

exec "$@"
