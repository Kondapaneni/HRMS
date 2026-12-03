# Stage 1: Build Frontend
FROM node:20-alpine AS frontend-builder
WORKDIR /app
COPY frontend/package*.json ./
RUN npm install
COPY frontend/ .

# Declare the variables so Docker accepts them from Render
ARG VITE_SUPABASE_URL
ARG VITE_SUPABASE_ANON_KEY
ARG VITE_API_URL

# Make them available as environment variables for the Vite build step
ENV VITE_SUPABASE_URL=$VITE_SUPABASE_URL
ENV VITE_SUPABASE_ANON_KEY=$VITE_SUPABASE_ANON_KEY
ENV VITE_API_URL=$VITE_API_URL

# Copy backend files so Vite can resolve the raw HTML templates
COPY backend/ /backend/

RUN node --test tests/authResponse.test.mjs && npm run build
# Stage 2: Setup Backend and Combine
FROM php:8.2-apache

# Install dependencies for PostgreSQL
RUN apt-get update && apt-get install -y \
    libpq-dev \
    libwebp-dev \
    libjpeg62-turbo-dev \
    libpng-dev \
    libzip-dev \
    ca-certificates \
    curl \
    openssl \
    unzip \
    git \
    && docker-php-ext-configure gd --with-webp --with-jpeg \
    && docker-php-ext-install pdo pdo_pgsql gd zip \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Public CA from Supabase Studio's official certificate distribution.
# Fail the build if the certificate differs from the reviewed root fingerprint.
RUN mkdir -p /usr/local/share/hrms \
    && curl --fail --silent --show-error --proto '=https' --tlsv1.2 \
       --retry 2 --connect-timeout 10 --max-time 30 \
       'https://supabase-downloads.s3-ap-southeast-1.amazonaws.com/prod/ssl/prod-ca-2021.crt' \
       -o /usr/local/share/hrms/supabase-root-ca.crt \
    && test "$(openssl x509 -in /usr/local/share/hrms/supabase-root-ca.crt -noout -fingerprint -sha256 | cut -d= -f2 | tr -d ':' | tr '[:lower:]' '[:upper:]')" = '807025AD50D4ED219D2C9C7D299C004F824EB00CF7F65AFEF607D07B72E6CAFA' \
    && openssl x509 -in /usr/local/share/hrms/supabase-root-ca.crt -noout -checkend 2592000 \
    && chmod 644 /usr/local/share/hrms/supabase-root-ca.crt

# Allow bounded multipart PDF requests; individual routes enforce stricter byte limits.
RUN printf 'upload_max_filesize=50M\npost_max_size=55M\n' > /usr/local/etc/php/conf.d/private-file-uploads.ini

# Enable Apache mod_rewrite and mod_headers
RUN a2enmod rewrite headers

# Update Apache configuration to use the public folder as DocumentRoot
ENV APACHE_DOCUMENT_ROOT /var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf
RUN sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf
RUN sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

# Set working directory
WORKDIR /var/www/html

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Copy backend application files
COPY backend/ .

# Copy built frontend files to the public directory
COPY --from=frontend-builder /app/dist/ ./public/

# Install PHP dependencies
# Set COMPOSER_ALLOW_SUPERUSER to 1 to run as root during build
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer install --no-dev --optimize-autoloader

# Reject broken authentication code before publishing a deployment.
RUN find public src tests bin -type f -name '*.php' -print0 | xargs -0 -n 1 php -l && php tests/auth_security.php && php tests/authorization_security.php && php tests/database_security.php && php tests/storage_security.php && php tests/employee_profile.php

# Set permissions
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

# Copy and set entrypoint script that passes env vars to Apache
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/docker-entrypoint.sh && chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 80

CMD ["docker-entrypoint.sh"]
