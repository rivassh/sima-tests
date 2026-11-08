# ســـیــمـا Complete Deployment Guide

## Prerequisites

### On Build Machine (has internet access)
- Docker installed
- Required base images available locally

### On Target Server (ai-srv - NO internet)
- Ubuntu/Debian with sudo access
- 4GB+ RAM, 20GB+ disk

---

## Step 1: Save Docker Images (on build machine)

```bash
# Save required base images
docker save nginx:alpine -o /tmp/nginx.tar
docker save pgvector/pgvector:pg16 -o /tmp/pgvector.tar
docker save redis:alpine -o /tmp/redis.tar

# Verify
ls -lh /tmp/nginx.tar /tmp/pgvector.tar /tmp/redis.tar
```

---

## Step 2: Transfer to ai-srv

```bash
scp /tmp/nginx.tar /tmp/pgvector.tar /tmp/redis.tar aiadmin@ai-srv:/tmp/
scp /opt/ymls/sima-full-deploy.tar.gz aiadmin@ai-srv:/tmp/
```

---

## Step 3: Load Images on ai-srv

```bash
ssh aiadmin@ai-srv << 'EOF'
docker load -i /tmp/nginx.tar
docker load -i /tmp/pgvector.tar
docker load -i /tmp/redis.tar

# Verify loaded
docker images | grep -E "nginx|pgvector|redis"
EOF
```

---

## Step 4: Extract and Deploy on ai-srv

```bash
ssh aiadmin@ai-srv << 'DEPLOY_EOF'
set -e

# Extract project
cd /opt
tar -xzf /tmp/sima-full-deploy.tar.gz
cd sima-full-deploy

# Remove unnecessary files
rm -rf .git node_modules vendor storage/logs/* storage/framework/cache/* storage/framework/sessions/* storage/framework/views/* bootstrap/cache/*

# Create production .env
cat > .env << 'ENV'
APP_NAME=ســـیــمـا
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=http://ai-srv
LOG_CHANNEL=stack
LOG_LEVEL=error

DB_CONNECTION=pgsql
DB_HOST=postgres
DB_PORT=5432
DB_DATABASE=sima
DB_USERNAME=sima_user
DB_PASSWORD=ChangeMe123!

BROADCAST_DRIVER=log
CACHE_DRIVER=redis
FILESYSTEM_DISK=local
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
SESSION_LIFETIME=120

REDIS_HOST=redis
REDIS_PORT=6379

LLM_BASE_URL=http://modular-mimo-adapter:8000
LLM_API_KEY=your_mimo_api_key_here
MODULAR_MIMO_ADAPTER_BASE_URL=http://modular-mimo-adapter:8000
OPENROUTER_BASE_URL=https://openrouter.ai/api/v1
MODEL_NAME=youse
UPSTREAM_MODEL=cohere/north-mini-code:free
DAILY_LIMIT=50
COOLDOWN_SECONDS=3600
ENV

# Generate app key
php artisan key:generate

# Start all services
docker compose up -d --build

# Wait for services to be healthy
echo "Waiting for services..."
sleep 30

# Run migrations
docker exec sima-app php artisan migrate --force

# Verify deployment
docker compose ps
docker exec sima-app php artisan health:check

DEPLOY_EOF
```

---

## Step 5: Alternative - Native Deployment (if Docker fails)

If Docker networking issues persist, deploy natively:

```bash
ssh aiadmin@ai-srv << 'NATIVE_EOF'
set -e

# Install system packages
sudo apt update
sudo apt install -y \
    php8.3 php8.3-fpm php8.3-pgsql php8.3-mbstring php8.3-xml \
    php8.3-curl php8.3-zip php8.3-redis php8.3-gd \
    composer nginx postgresql postgresql-contrib redis-server \
    python3 python3-pip git curl unzip

# Install Python dependencies
pip3 install hazm==0.10.0 numpy==1.26.4 scikit-learn==1.4.2 python-dateutil==2.9.0.post0

# Setup PostgreSQL
sudo -u postgres psql -c "CREATE USER sima_user WITH PASSWORD 'ChangeMe123!';"
sudo -u postgres psql -c "CREATE DATABASE sima OWNER sima_user;"
sudo -u postgres psql -d sima -c "CREATE EXTENSION IF NOT EXISTS vector;"

# Setup Redis
sudo systemctl enable redis-server
sudo systemctl start redis-server

# Deploy modular-mimo-adapter
mkdir -p /opt/services/mimo-adapter
cp -r /opt/sima-full-deploy/services/modular-mimo-adapter/* /opt/services/mimo-adapter/
cd /opt/services/mimo-adapter
pip3 install . "fastapi>=0.100.0" "uvicorn[standard]>=0.23.0"
cat > .env << 'MIMO_ENV'
PORT=8080
UPSTREAM_MODEL=cohere/north-mini-code:free
DAILY_LIMIT=50
COOLDOWN_SECONDS=3600
MIMO_ENV
nohup python3 -m uvicorn mimo_adapter.server:app --host 0.0.0.0 --port 8080 > /var/log/mimo-adapter.log 2>&1 &

# Deploy sima-nlp-worker
mkdir -p /opt/nlp-worker
cp -r /opt/sima-full-deploy/modules/nlp-worker/* /opt/nlp-worker/
cd /opt/nlp-worker
pip3 install -r requirements.txt

# Build ســـیــمـا app
cd /opt/sima-full-deploy
composer install --no-interaction
npm install
npm run build

# Migrate database
php artisan migrate --force

# Configure Nginx
sudo tee /etc/nginx/sites-available/sima << 'NGINX'
server {
    listen 80;
    server_name ai-srv;
    root /opt/sima-full-deploy/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
NGINX

sudo ln -sf /etc/nginx/sites-available/sima /etc/nginx/sites-enabled/sima
sudo nginx -t && sudo systemctl reload nginx

# Start PHP-FPM
sudo systemctl enable php8.3-fpm
sudo systemctl start php8.3-fpm

# Start queue workers
cd /opt/sima-full-deploy
nohup php artisan queue:work --sleep=3 --tries=3 > /var/log/sima-queue.log 2>&1 &
nohup php artisan schedule:work > /var/log/sima-schedule.log 2>&1 &

echo "Native deployment complete!"
echo "Chat: http://ai-srv/chat"
NATIVE_EOF
```

---

## Step 6: Verify Deployment

```bash
# Health check
curl http://ai-srv/health

# Chat interface
curl -I http://ai-srv/chat

# API test
curl -X POST http://ai-srv/api/v1/chat/query \
  -H "Content-Type: application/json" \
  -d '{"model":"youse","messages":[{"role":"user","content":"سلام"}]}'
```

Expected responses:
- `/health` → `200 OK` with JSON
- `/chat` → `200 OK` (HTML page)
- `/api/v1/chat/query` → `200 OK` or `401` (requires auth)

---

## Troubleshooting

### Database connection failed
```bash
# Check PostgreSQL
docker exec sima-db pg_isready -U sima_user -d sima
# Or native
sudo -u postgres psql -d sima -c "\dt"
```

### Redis connection failed
```bash
# Docker
docker exec sima-redis redis-cli ping
# Native
redis-cli ping
```

### LLM adapter not responding
```bash
# Docker
docker logs modular-mimo-adapter
# Native
curl http://localhost:8080/health
```

### Nginx 502 Bad Gateway
```bash
# Check PHP-FPM
sudo systemctl status php8.3-fpm
# Check socket
ls -la /run/php/php8.3-fpm.sock
```

### Permissions
```bash
cd /opt/sima-full-deploy
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R 775 storage bootstrap/cache
```

---

## Service Ports

| Service | Port | Description |
|---------|------|-------------|
| Nginx | 80 | Main web server |
| ســـیــمـا App | 9000 | PHP-FPM (internal) |
| PostgreSQL | 5432 | Database |
| Redis | 6379 | Cache/Queue |
| MiMo Adapter | 8080 | LLM Gateway |
| NLP Worker | 8001 | Python worker (if exposed) |

---

## Maintenance

```bash
# View logs
docker compose logs -f sima-app
docker compose logs -f modular-mimo-adapter

# Restart services
docker compose restart sima-app

# Update code
cd /opt/sima-full-deploy
git pull
composer install --no-dev
npm run build
docker compose restart sima-app

# Backup database
docker exec sima-db pg_dump -U sima_user sima > backup_$(date +%F).sql
```

---

## Quick Commands Reference

```bash
# Full status
docker compose ps

# Stop all
docker compose down

# Start all
docker compose up -d

# Rebuild specific service
docker compose build sima-app && docker compose up -d sima-app

# Database migrations
docker exec sima-app php artisan migrate --force

# Clear caches
docker exec sima-app php artisan cache:clear
docker exec sima-app php artisan config:clear
docker exec sima-app php artisan view:clear

# Queue management
docker exec sima-app php artisan queue:work
docker exec sima-app php artisan queue:failed
docker exec sima-app php artisan queue:retry all
```