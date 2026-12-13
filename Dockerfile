# Inventori Pro — image aplikasi PHP/Apache (dipakai dengan docker-compose.yml)
FROM php:8.2-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends libzip-dev \
 && docker-php-ext-install pdo_mysql zip \
 && a2enmod rewrite \
 && apt-get clean \
 && rm -rf /var/lib/apt/lists/*

COPY . /var/www/html/
RUN chown -R www-data:www-data /var/www/html/uploads \
 && chmod -R 775 /var/www/html/uploads

EXPOSE 80
