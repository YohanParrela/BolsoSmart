FROM php:8.4-apache

RUN docker-php-ext-install pdo_mysql

COPY app/db.php /var/www/db.php
COPY app/public/ /var/www/html/
