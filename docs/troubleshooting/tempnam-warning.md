# `tempnam(): file created in the system's temporary directory` Warning

## Problem

When starting a fresh clone of the project and running the Docker containers, you may see this PHP warning:

```
tempnam(): file created in the system's temporary directory
```

This typically appears in Laravel logs or when running Artisan commands inside the container.

## Root Cause

The PHP `tempnam()` function creates temporary files in the system's temp directory (usually `/tmp`). In Docker containers, this directory may not have proper write permissions for the PHP-FPM user (typically `www-data` with UID 33).

The Dockerfile uses `php:8.3-fpm` as base image, which runs as `www-data` user. If `/tmp` doesn't have world-writable permissions (1777), PHP cannot create temporary files.

## Solution

### Option 1: Fix in Dockerfile (Recommended)

Add to the `Dockerfile` before the `WORKDIR` line:

```dockerfile
# Ensure /tmp has proper permissions for www-data user
RUN chmod 1777 /tmp
```

### Option 2: Set Custom Temp Directory in PHP Config

Add to `Dockerfile`:

```dockerfile
# Set custom temp directory with proper permissions
RUN mkdir -p /var/www/websites/sima/storage/framework/temp && \
    chown -R www-data:www-data /var/www/websites/sima/storage/framework/temp && \
    chmod 1777 /var/www/websites/sima/storage/framework/temp
```

Then add to PHP configuration:

```dockerfile
RUN echo 'upload_tmp_dir = /var/www/websites/sima/storage/framework/temp' >> /usr/local/etc/php/conf.d/temp.ini && \
    echo 'sys_temp_dir = /var/www/websites/sima/storage/framework/temp' >> /usr/local/etc/php/conf.d/temp.ini
```

### Option 3: Quick Fix at Runtime

If you need an immediate fix without rebuilding:

```bash
docker compose exec sima-app chmod 1777 /tmp
```

## Verification

After applying the fix, verify by running inside the container:

```bash
docker compose exec sima-app php -r "echo tempnam('/tmp', 'test');"
```

Should output a valid temp file path without warnings.

## Related Files

- `/home/hamid/sima-dev/Dockerfile` - Base image configuration
- `/home/hamid/sima-dev/docker-compose.yml` - Service definitions
- Laravel config: `config/filesystems.php`, `config/cache.php`, `config/session.php`

## Prevention

Always ensure the Dockerfile includes proper temp directory permissions when using `php:*-fpm` base images. This is a common issue with PHP-FPM in Docker containers.