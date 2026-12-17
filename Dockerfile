# ---------- Tahap 1: build CSS/JS (Vite) ----------
FROM node:20 AS assets
WORKDIR /app
COPY package*.json ./
RUN npm install --legacy-peer-deps --no-audit --no-fund
COPY . .
RUN npm run build

# ---------- Tahap 2: aplikasi Laravel (PHP + Apache) ----------
FROM php:8.3-apache

RUN apt-get update && apt-get install -y \
      git unzip libzip-dev libpq-dev libpng-dev libjpeg62-turbo-dev libwebp-dev \
 && docker-php-ext-configure gd --with-jpeg --with-webp \
 && docker-php-ext-install pdo_mysql pdo_pgsql zip gd bcmath opcache \
 && a2enmod rewrite deflate headers \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Apache diarahkan ke folder public Laravel
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' \
    /etc/apache2/sites-available/*.conf \
    /etc/apache2/apache2.conf \
    /etc/apache2/conf-available/*.conf

# OPcache: code never changes inside a running container, so skip timestamp checks
RUN { \
      echo 'opcache.enable=1'; \
      echo 'opcache.memory_consumption=128'; \
      echo 'opcache.interned_strings_buffer=16'; \
      echo 'opcache.max_accelerated_files=10000'; \
      echo 'opcache.validate_timestamps=0'; \
    } > /usr/local/etc/php/conf.d/zz-opcache-prod.ini

# Gzip text assets; Vite file names carry a content hash, so /build can be cached for a year
RUN { \
      echo '<IfModule mod_deflate.c>'; \
      echo '  AddOutputFilterByType DEFLATE text/html text/css text/plain text/xml text/javascript application/javascript application/json image/svg+xml'; \
      echo '</IfModule>'; \
      echo '<IfModule mod_headers.c>'; \
      echo '  <Location "/build/">'; \
      echo '    Header set Cache-Control "public, max-age=31536000, immutable"'; \
      echo '  </Location>'; \
      echo '</IfModule>'; \
    } > /etc/apache2/conf-available/floristsync-perf.conf \
 && a2enconf floristsync-perf

WORKDIR /var/www/html
COPY . .
COPY --from=assets /app/public/build ./public/build

RUN composer install --no-dev --optimize-autoloader --no-interaction \
 && mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache

# Saat container jalan: pakai port dari Render, migrate, jalankan scheduler sebagai www-data, lalu start Apache.
# The scheduler loop restarts schedule:work if it ever exits.
CMD sed -i "s/Listen 80/Listen ${PORT:-10000}/" /etc/apache2/ports.conf \
 && sed -i "s/:80>/:${PORT:-10000}>/" /etc/apache2/sites-available/000-default.conf \
 && php artisan config:cache && { php artisan route:cache || true; } \
 && { php artisan view:cache || true; } && { php artisan icons:cache || true; } \
 && php artisan migrate --force \
 && chown -R www-data:www-data storage bootstrap/cache \
 && { su -s /bin/sh www-data -c 'while true; do php artisan schedule:work; sleep 5; done' & } \
 && apache2-foreground
