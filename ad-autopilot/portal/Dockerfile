FROM php:8.3-cli
RUN apt-get update && apt-get install -y --no-install-recommends libcurl4-openssl-dev libonig-dev \
    && docker-php-ext-install pdo_mysql \
    && for ext in curl mbstring session; do php -m | grep -ixq "$ext" || docker-php-ext-install "$ext"; done \
    && rm -rf /var/lib/apt/lists/* \
    && printf 'upload_max_filesize=10M\npost_max_size=12M\ndisplay_errors=Off\nlog_errors=On\nexpose_php=Off\n' > "$PHP_INI_DIR/conf.d/portal.ini"
WORKDIR /portal
COPY public ./public
COPY src ./src
RUN mkdir -p storage && chown www-data:www-data storage
USER www-data
ENV PHP_CLI_SERVER_WORKERS=4
EXPOSE 80
CMD ["php", "-S", "0.0.0.0:80", "-t", "public", "public/index.php"]
