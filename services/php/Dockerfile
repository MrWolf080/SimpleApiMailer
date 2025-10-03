# Используем официальный образ PHP с Apache
FROM php:8.4-apache

# Установка зависимостей
RUN apt-get update && apt-get install -y \
libpq-dev \
&& docker-php-ext-install pdo pdo_pgsql

# Включаем mod_rewrite для Apache
RUN a2enmod rewrite

# Устанавливаем права
RUN chown -R www-data:www-data /var/www/html
