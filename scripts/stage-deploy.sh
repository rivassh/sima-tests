#!/usr/bin/env bash
# scripts/stage-deploy.sh
# SIMA project-specific stage deployment
# Runs composer install and Laravel migrations

set -euo pipefail

echo "=== SIMA Stage Deploy ==="

# Composer install
if [[ -f "composer.json" ]]; then
  echo "Running composer install..."
  composer install --no-dev --optimize-autoloader --no-interaction
fi

# Laravel migrations
if [[ -f "artisan" ]]; then
  echo "Running Laravel migrations..."
  php artisan migrate --force --no-interaction
  
  # Clear caches
  php artisan config:clear --no-interaction || true
  php artisan route:clear --no-interaction || true
  php artisan view:clear --no-interaction || true
  php artisan cache:clear --no-interaction || true
fi

# Build frontend assets if package.json exists
if [[ -f "package.json" && -f "vite.config.js" ]]; then
  if command -v npm &>/dev/null; then
    echo "Building frontend assets..."
    npm ci --prefer-offline --no-audit 2>/dev/null || npm install --prefer-offline --no-audit
    npm run build 2>/dev/null || true
  fi
fi

echo "=== SIMA Stage Deploy Complete ==="