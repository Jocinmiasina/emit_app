FROM php:8.2-cli

# Install PDO MySQL extensions
RUN docker-php-ext-install pdo pdo_mysql mysqli

# Copy project files
COPY . /var/www/html/

WORKDIR /var/www/html

EXPOSE 8080

# Start PHP built-in server on port 8080
CMD ["php", "-S", "0.0.0.0:8080", "-t", "/var/www/html"]