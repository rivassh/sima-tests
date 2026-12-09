FROM php:8.4-fpm

ENV HTTP_PROXY=http://localhost:8889
ENV HTTPS_PROXY=http://localhost:8889
ENV ALL_PROXY=http://localhost:8889
ENV NO_PROXY=localhost,127.0.0.1

RUN echo 'Acquire::http::Proxy "http://localhost:8889";' > /etc/apt/apt.conf.d/01proxy && \
    echo 'Acquire::https::Proxy "http://localhost:8889";' >> /etc/apt/apt.conf.d/01proxy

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

# Configure PHP-FPM to listen on TCP port 9000 for nginx
RUN echo '[www]' > /usr/local/etc/php-fpm.d/www.conf && \
    echo 'user = www-data' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo 'group = www-data' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo 'listen = 9000' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo 'listen.owner = www-data' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo 'listen.group = www-data' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo 'listen.mode = 0660' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo '' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo 'pm = dynamic' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo 'pm.max_children = 50' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo 'pm.start_servers = 5' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo 'pm.min_spare_servers = 5' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo 'pm.max_spare_servers = 35' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo 'pm.max_requests = 500' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo '' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo 'access.log = /proc/self/fd/2' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo 'slowlog = /proc/self/fd/2' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo 'request_slowlog_timeout = 10s' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo 'request_terminate_timeout = 180s' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo '' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo 'security.limit_extensions = .php' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo '' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo 'env[PATH] = /usr/local/bin:/usr/bin:/bin' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo 'env[APP_ENV] = ${APP_ENV}' >> /usr/local/etc/php-fpm.d/www.conf && \
    echo 'env[APP_DEBUG] = ${APP_DEBUG}' >> /usr/local/etc/php-fpm.d/www.conf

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
    && php artisan package:discover --ansi

# Build frontend assets (if needed)
# RUN npm install && npm run build

EXPOSE 9000
CMD ["php-fpm"]
