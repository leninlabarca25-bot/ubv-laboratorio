# Imagen oficial PHP 8.2 + Apache (Debian Bookworm)
# Se usa Debian (no Alpine) para asegurar iconv //TRANSLIT en reportes PDF.
FROM php:8.2-apache

ENV DEBIAN_FRONTEND=noninteractive

# Instalar dependencias del sistema:
# - libpq-dev: compilación de pdo_pgsql y pgsql
# - mariadb-server / mariadb-client: motor MySQL/MariaDB embebido para Render Free
# - ca-certificates: conexiones TLS/SSL a Render PostgreSQL y MySQL externos
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libpq-dev \
        mariadb-server \
        mariadb-client \
        ca-certificates \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mysqli pdo_pgsql pgsql \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Configuración de Apache, PHP y MariaDB
RUN echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername \
    && sed -ri 's/Listen 80/Listen 10000/g' /etc/apache2/ports.conf

COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/mpm_prefork.conf /etc/apache2/mods-available/mpm_prefork.conf
COPY docker/php-render.ini /usr/local/etc/php/conf.d/99-render.ini
COPY docker/mariadb-lowmem.cnf /etc/mysql/mariadb.conf.d/99-ubv-lowmem.cnf

# Pre-inicializar /var/lib/mysql ya con el perfil de baja memoria aplicado
RUN rm -rf /var/lib/mysql/* \
    && mkdir -p /run/mysqld /var/lib/mysql \
    && chown -R mysql:mysql /run/mysqld /var/lib/mysql \
    && mariadb-install-db --user=mysql --datadir=/var/lib/mysql --auth-root-authentication-method=normal

# Copiar la aplicación PHP al DocumentRoot
COPY ubv-lab/ /var/www/html/

# Limpiar archivos de Windows innecesarios dentro del contenedor
RUN rm -f /var/www/html/INICIAR_SISTEMA.bat \
    && chown -R www-data:www-data /var/www/html \
    && chmod -R u=rwX,go=rX /var/www/html

# Script de arranque (garantiza saltos de línea LF en Linux)
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh \
    && chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 10000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
