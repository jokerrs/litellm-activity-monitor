ARG PHP_VERSION=8.6
FROM php:${PHP_VERSION}-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo_pgsql \
    && php -r 'exit(extension_loaded("curl") && extension_loaded("pdo_pgsql") ? 0 : 1);' \
    && rm -rf /var/lib/apt/lists/* \
    && printf '%s\n' 'expose_php=Off' 'display_errors=Off' 'log_errors=On' \
       'date.timezone=UTC' 'zend.exception_ignore_args=On' 'memory_limit=96M' \
       >/usr/local/etc/php/conf.d/monitor.ini \
    && printf '%s\n' 'ServerName localhost' 'ServerTokens Prod' 'ServerSignature Off' \
       '<Directory /var/www/html>' 'Options -Indexes' 'AllowOverride None' '</Directory>' \
       >/etc/apache2/conf-available/monitor.conf \
    && a2enconf monitor \
    && sed -i -E 's@^([[:space:]]*)CustomLog .*@\1CustomLog /dev/null common@' /etc/apache2/sites-available/000-default.conf \
    && apache2ctl configtest
COPY src/ /var/www/src/
COPY public/ /var/www/html/
RUN find /var/www/src /var/www/html -type d -exec chmod 755 {} + \
    && find /var/www/src /var/www/html -type f -exec chmod 644 {} + \
    && find /var/www/src /var/www/html -name '*.php' -print0 | xargs -0 -n1 php -l
EXPOSE 80
