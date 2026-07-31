FROM php:8.2-apache

# Cia no mametraka tsara ny extension MySQL
RUN docker-php-ext-install pdo pdo_mysql mysqli

# Kopihina ao amin'ny serviera ny rakitra rehetra
COPY . /var/www/html/

# Ampandehanina ny mod_rewrite an'ny Apache
RUN a2enmod rewrite

EXPOSE 80