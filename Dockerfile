FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libcurl4-openssl-dev libonig-dev libjpeg62-turbo-dev libpng-dev libwebp-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j2 curl fileinfo gd mbstring mysqli pdo_mysql \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite headers \
    && sed -ri '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf

RUN printf '%s\n' \
    'upload_max_filesize=100M' \
    'post_max_size=110M' \
    'max_execution_time=600' \
    'memory_limit=512M' \
    > /usr/local/etc/php/conf.d/zz-site.ini

COPY . /var/www/html/

RUN mkdir -p /var/www/html/cache /var/www/html/uploads \
    && chown -R www-data:www-data /var/www/html/cache /var/www/html/uploads
EXPOSE 80
