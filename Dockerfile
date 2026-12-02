FROM php:8.4-apache

# Instalar dependencias del sistema y extensiones PHP (incluyendo intl y exif)
RUN apt-get update && apt-get install -y \
    git unzip libpq-dev libpng-dev libjpeg-dev libfreetype6-dev libzip-dev libicu-dev nodejs npm \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_pgsql pgsql gd zip bcmath intl exif \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# Apuntar Apache a la carpeta public/ de Laravel
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# Instalar Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY . .

# 1. Instalar dependencias de PHP
RUN composer install --no-dev --optimize-autoloader --no-interaction

# 2. Compilar assets del frontend
RUN npm ci && npm run build && rm -rf node_modules

# Permisos de escritura para Laravel
RUN chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# Ejecutar migraciones al arrancar y levantar Apache
CMD php artisan migrate --force && apache2-foreground