# tiket.ku - PHP 8.2 + Apache
FROM php:8.2-apache

RUN docker-php-ext-install pdo_mysql

# The app uses the fixed URL path /event_ticketing/, so it lives in that folder.
WORKDIR /var/www/html/event_ticketing
COPY . /var/www/html/event_ticketing

# Open http://localhost:8080/ and get sent to the app.
RUN printf '<?php header("Location: /event_ticketing/public/index.php"); exit;\n' > /var/www/html/index.php \
 && mkdir -p public/uploads/events public/uploads/proofs \
 && chown -R www-data:www-data /var/www/html

# Database settings are read from these variables (see config/database.php).
ENV DB_HOST=db \
    DB_NAME=tiketku \
    DB_USER=tiketku \
    DB_PASS=tiketku_pass

EXPOSE 80
