FROM php:8.4-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo_pgsql \
    && rm -rf /var/lib/apt/lists/* \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf '%s\n' 'upload_max_filesize=5M' > "$PHP_INI_DIR/conf.d/kinomonster.ini"

COPY *.php *.html /var/www/html/
COPY api/ /var/www/html/api/
COPY config/ /var/www/html/config/
COPY css/ /var/www/html/css/
COPY js/ /var/www/html/js/
COPY pages/ /var/www/html/pages/
COPY photos/ /var/www/html/photos/

RUN chown -R www-data:www-data /var/www/html/photos \
    && printf '%s\n' \
       'DirectoryIndex index.php project.php' \
       'SetEnvIf X-Forwarded-Proto "^https$" HTTPS=on' \
       '<LocationMatch "^/(?:config|database|(?:pages/)?(?:forgot-password|reset-password)\.php)(?:/|$)">' \
       '  Require all denied' \
       '</LocationMatch>' > /etc/apache2/conf-available/kinomonster.conf \
    && a2enconf kinomonster
