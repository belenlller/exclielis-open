# Stage 1a: Composer dependencies (to resolve Ziggy during Vite build)
FROM composer:2.8 AS composer-builder
WORKDIR /app
COPY composer.* ./
RUN composer install --no-dev --no-scripts --no-interaction --ignore-platform-reqs

# Stage 1b: Build assets (Vite)
FROM node:24-alpine AS node-builder
WORKDIR /app
COPY package*.json ./
RUN npm ci
COPY . .
COPY --from=composer-builder /app/vendor ./vendor
RUN npm run build

# Stage 2: Production PHP environment
FROM php:8.5-apache AS php-prod

# Configurar Apache document root a public/
ENV APACHE_DOCUMENT_ROOT /var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf
RUN sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# Habilitar mod_rewrite y headers de Apache
RUN a2enmod rewrite headers

# Instalar dependencias del sistema y extensiones de PHP necesarias
RUN apt-get update && apt-get install -y \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libzip-dev \
    libsqlite3-dev \
    zip \
    unzip \
    git \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) gd pdo_mysql pdo_sqlite zip opcache \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Configurar Opcache para producción
COPY docker/opcache.ini /usr/local/etc/php/conf.d/opcache.ini

# Descargar e instalar Composer
COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer

# Configurar directorio de trabajo
WORKDIR /var/www/html

# Copiar la aplicación
COPY . .

# Eliminar build y node_modules locales (por si acaso) y copiar el build de producción del stage 1
RUN rm -rf public/build node_modules
COPY --from=node-builder /app/public/build ./public/build

# Instalar dependencias de PHP sin las de desarrollo
RUN composer install --no-dev --optimize-autoloader --no-interaction

# Asegurar permisos correctos para Laravel
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

# Puerto por defecto para Cloud Run (Apache escucha en 80 de forma predeterminada, lo cambiamos a 8080)
RUN sed -ri -e 's!Listen 80!Listen 8080!g' /etc/apache2/ports.conf
RUN sed -ri -e 's!:80!:8080!g' /etc/apache2/sites-available/*.conf

# Copiar script de entrada
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

# Exponer el puerto 8080
EXPOSE 8080

ENTRYPOINT ["entrypoint.sh"]
CMD ["apache2-foreground"]
