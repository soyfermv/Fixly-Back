# Cambiamos a la imagen con Apache incluido
FROM php:8.2.35-apache

# Mostramos la versión de PHP en los registros de construcción de Render.
RUN php -v
 
# Habilitamos mod_rewrite de Apache (necesario para las URLs amigables de Laravel)
RUN a2enmod rewrite
 
# Configuramos el DocumentRoot de Apache para que apunte a la carpeta /public de Laravel
ENV APACHE_DOCUMENT_ROOT /var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf
RUN sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf
 
# Establecemos el directorio de trabajo (Apache usa html por defecto)
WORKDIR /var/www/html
 
# Instalamos las dependencias del sistema necesarias
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    libzip-dev \
    libicu-dev \
    libpq-dev \
    zip \
    unzip \
    && curl -fsSL https://deb.nodesource.com/setup_20.x | bash - \
    && apt-get install -y nodejs \
    && apt-get clean && rm -rf /var/lib/apt/lists/*
 
# Instalamos las extensiones de PHP
RUN docker-php-ext-install pdo_mysql pdo_pgsql mbstring exif pcntl bcmath gd zip intl
 
# Instalamos y configuramos Xdebug
RUN pecl install xdebug \
    && docker-php-ext-enable xdebug
 
RUN echo "xdebug.mode=debug" >> /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini \
    && echo "xdebug.client_host=host.docker.internal" >> /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini \
    && echo "xdebug.client_port=9003" >> /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini \
    && echo "xdebug.start_with_request=yes" >> /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini \
    && echo "xdebug.discover_client_host=0" >> /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini
 
# Instalamos Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Copiamos archivos de dependencias
COPY composer.json composer.lock ./
COPY package.json package-lock.json ./

# Instalamos dependencias (CON dev esta vez)
RUN composer install --no-interaction --no-progress --no-scripts
RUN npm install --quiet
# Copiamos el resto del código
COPY . .

# Generamos autoload y ejecutamos scripts
RUN composer dump-autoload --optimize --no-interaction || true
RUN php artisan package:discover --ansi || true

# Creamos directorios y permisos
RUN mkdir -p storage/framework/sessions \
    storage/framework/views \
    storage/framework/cache \
    storage/logs \
    bootstrap/cache && \
    chown -R www-data:www-data /var/www/html && \
    chmod -R 775 storage bootstrap/cache
 
# Exponemos puertos
EXPOSE 80 9003
