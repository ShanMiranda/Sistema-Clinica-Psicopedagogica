
# ==========================================
# ETAPA 1: ENTORNO PHP Y LARAVEL
# ==========================================

FROM php:8.3-fpm-bookworm AS runtime

# Instalar dependencias del sistema
RUN apt-get update && apt-get install -y \
    git \
    unzip \
    libpq-dev \
    libicu-dev \
    libzip-dev \
    libonig-dev \
    libxml2-dev \
    libcurl4-openssl-dev \
    && docker-php-ext-install \
    intl \
    pdo_pgsql \
    pgsql \
    curl \
    dom \
    xml \
    mbstring \
    bcmath \
    opcache \
    zip \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Instalar Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Directorio de trabajo
WORKDIR /var/www/html

# Copiar archivos de dependencias
COPY composer.json composer.lock ./

# Instalar dependencias PHP
RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader \
    --no-scripts

# Copiar el resto del proyecto
COPY . .

# Generar autoload y ejecutar los scripts correspondientes
RUN composer dump-autoload --optimize

# Preparar directorios de Laravel
RUN mkdir -p \
    storage/framework/cache \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

EXPOSE 9000

CMD ["php-fpm"]


# ==========================================
# ETAPA 2: SERVIDOR WEB NGINX
# ==========================================

FROM nginx:alpine AS web

# Copiar los archivos públicos de Laravel
COPY --from=runtime /var/www/html/public /var/www/html/public

# Copiar la configuración de Nginx
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
