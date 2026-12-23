#!/bin/sh
# Syntraiq konténer belépési pont.
# - php-fpm szolgáltatás: storage könyvtárak + idempotens telepítés
#   (üres DB-be séma/minta a APP_MODE szerint, meglévő DB-t nem bánt).
# - nginx szolgáltatás (web): csak az nginx indul.
set -eu

protect_password_file() {
    # A kezdeti jelszó fájlja maradjon root-only, a webszerver ne olvashassa.
    if [ -f storage/jenci-initial-password.txt ]; then
        chown root:root storage/jenci-initial-password.txt 2>/dev/null || true
        chmod 600 storage/jenci-initial-password.txt 2>/dev/null || true
    fi
}

mkdir -p storage/logs storage/backups storage/uploads storage/mpdf
chown -R www-data:www-data storage 2>/dev/null || true
chmod 750 storage storage/backups 2>/dev/null || true
protect_password_file

if [ "$1" = "php-fpm" ] && [ "${INSTALL_ON_START:-1}" = "1" ]; then
    # A telepítő vár az adatbázisra, meglévő telepítésnél nem töröl
    # és módot sem vált; a jenci kezdeti jelszava a storage volume-ra
    # kerül (jenci-initial-password.txt), csak ha még nincs fiók.
    php tools/install.php --skip-config --wait="${DB_WAIT_SECONDS:-60}"
    chown -R www-data:www-data storage 2>/dev/null || true
    protect_password_file
fi

exec "$@"
