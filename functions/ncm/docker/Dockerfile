# phpIPAM with NCM for testing (not a production image).
# Build context: repository root, see compose.yml.
FROM ubuntu:24.04

ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update && apt-get install -y --no-install-recommends \
        apache2 libapache2-mod-php8.3 php8.3-cli php8.3-mysql php8.3-gmp php8.3-gd php8.3-snmp \
        php8.3-curl php8.3-mbstring php8.3-xml php8.3-ldap php8.3-intl php-pear \
        snmp iputils-ping fping ca-certificates unzip git cron \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# webroot is public/, the rest of the repository stays outside of it
RUN sed -ri 's#DocumentRoot /var/www/html#DocumentRoot /var/www/phpipam/public#' /etc/apache2/sites-available/000-default.conf \
    && printf '<Directory /var/www/phpipam/public>\n  AllowOverride All\n  Require all granted\n</Directory>\n' > /etc/apache2/conf-enabled/phpipam.conf

WORKDIR /var/www/phpipam
COPY . /var/www/phpipam
RUN if [ ! -f vendor/autoload.php ]; then php composer.phar install --no-dev --no-interaction --prefer-dist; fi \
    && cp config.docker.php config.php \
    && chown -R www-data:www-data /var/www/phpipam

# queued NCM runs that the browser did not start
RUN echo '* * * * * www-data php /var/www/phpipam/functions/scripts/ncm_worker.php >/dev/null 2>&1' > /etc/cron.d/ncm

COPY functions/ncm/docker/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh
EXPOSE 80
ENTRYPOINT ["/entrypoint.sh"]
