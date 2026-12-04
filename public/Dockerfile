
FROM php:8.3-apache

# Install PostgreSQL dependencies and PHP PDO PostgreSQL extension
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo_pgsql \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# Set Apache document root
ENV APACHE_DOCUMENT_ROOT=/var/www/html

# Copy public API files into Apache document root
COPY public/ /var/www/html/

# Copy private application/database code outside public directory
COPY src/ /var/www/src/

# Set correct file permissions
RUN chown -R www-data:www-data /var/www/html /var/www/src

# Configure Apache to use Render's assigned port
RUN printf '%s\n' \
    '#!/bin/sh' \
    'set -eu' \
    'PORT="${PORT:-10000}"' \
    'sed -ri "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf' \
    'sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf' \
    'exec apache2-foreground' \
    > /usr/local/bin/render-entrypoint \
    && chmod +x /usr/local/bin/render-entrypoint

EXPOSE 10000

CMD ["/usr/local/bin/render-entrypoint"]
