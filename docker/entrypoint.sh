#!/usr/bin/env bash
set -e

PORT="${PORT:-10000}"

# 1. Configurar el puerto dinámico asignado por Render en Apache
sed -ri "s/Listen [0-9]+/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# 2. Detectar si se debe iniciar MariaDB embebido o usar un servidor MySQL externo
USE_EMBEDDED="false"
if [ -z "${MYSQL_URL:-}" ]; then
    if [ -z "${MYSQL_HOST:-}" ] || [ "${MYSQL_HOST}" = "127.0.0.1" ] || [ "${MYSQL_HOST}" = "localhost" ]; then
        if [ "${MYSQL_EMBEDDED:-true}" != "false" ] && [ "${MYSQL_EMBEDDED:-true}" != "0" ]; then
            USE_EMBEDDED="true"
        fi
    fi
fi

if [ "${USE_EMBEDDED}" = "true" ]; then
    echo "[entrypoint] Iniciando MariaDB embebido en 127.0.0.1:3306 (perfil baja memoria)..."
    mkdir -p /run/mysqld /var/lib/mysql
    chown -R mysql:mysql /run/mysqld /var/lib/mysql

    if [ ! -d /var/lib/mysql/mysql ]; then
        mariadb-install-db --user=mysql --datadir=/var/lib/mysql >/dev/null
    fi

    mariadbd --user=mysql --datadir=/var/lib/mysql --socket=/run/mysqld/mysqld.sock --bind-address=127.0.0.1 --port=3306 &

    READY="0"
    for i in $(seq 1 30); do
        if mariadb-admin --socket=/run/mysqld/mysqld.sock ping --silent >/dev/null 2>&1; then
            READY="1"
            break
        fi
        sleep 1
    done

    if [ "${READY}" != "1" ]; then
        echo "[entrypoint] ADVERTENCIA: MariaDB embebido tardó en responder."
    fi

    export MYSQL_HOST="127.0.0.1"
    export MYSQL_PORT="3306"
    export MYSQL_DATABASE="${MYSQL_DATABASE:-ubv_laboratorio}"
    export MYSQL_USER="${MYSQL_USER:-ubv_app}"
    export MYSQL_PASSWORD="${MYSQL_PASSWORD:-ubv_embedded_pass}"
    export MYSQL_MODE="embedded"

    php /var/www/html/scripts/bootstrap_db.php --init-embedded-mysql
else
    export MYSQL_MODE="external"
    echo "[entrypoint] Modo MySQL externo detectado. MariaDB embebido desactivado."
fi

# 3. Inicializar esquemas (si están vacíos) y sincronizar PostgreSQL <-> MySQL
if [ "${AUTO_INIT_DB:-true}" != "false" ] && [ "${AUTO_INIT_DB:-true}" != "0" ]; then
    php /var/www/html/scripts/bootstrap_db.php
fi

echo "[entrypoint] Iniciando Apache en 0.0.0.0:${PORT}..."
exec apache2-foreground
