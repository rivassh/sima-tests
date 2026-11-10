FROM php:8.3-fpm

# Install system dependencies and PHP extensions
RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        curl \
        libpng-dev \
        libjpeg-dev \
        libfreetype6-dev \
        libzip-dev \
        libicu-dev \
        libonig-dev \
        libxml2-dev \
        libpq-dev \
        libsodium-dev \
        unzip \
        zip \
        supervisor

# Install Composer
RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

# Fix temp directory permissions for www-data user (prevents tempnam() warnings)
RUN chmod 1777 /tmp

# Configure and install PHP extensions
RUN docker-php-ext-configure gd --with-freetype --with-jpeg && \
    docker-php-ext-install -j$(nproc) \
        mysqli \
        pdo \
        pdo_mysql \
        pdo_pgsql \
        exif \
        gd \
        zip \
        bcmath \
        intl \
        pcntl \
        sodium

# Install Redis extension
RUN mkdir -p /usr/src/php/ext/redis && \
    curl -L -o /tmp/redis.tar.gz https://github.com/phpredis/phpredis/archive/6.3.0.tar.gz && \
    tar xfz /tmp/redis.tar.gz -C /usr/src/php/ext/redis --strip-components=1 && \
    rm /tmp/redis.tar.gz && \
    docker-php-ext-install redis

WORKDIR /var/www/websites/sima

# Allow long-running requests (LLM chat + JobVision collection can take 60-180s)
RUN echo 'max_execution_time = 180' >> /usr/local/etc/php.ini

# Copy application files (excluding vendor and git)
COPY . .
RUN rm -rf vendor && composer update --optimize-autoloader \
    && composer dump-autoload --optimize \
    && php artisan package:discover --ansi \
    && php artisan boost:install

# Build frontend assets (if needed)
# RUN npm install && npm run build

EXPOSE 9000
CMD ["php-fpm"]
