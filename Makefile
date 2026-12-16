.PHONY: art test shell logs up down index topic collection collections deploy

COMPOSE := docker compose -f docker-compose.dev.yml --profile app --profile test --profile db --profile cache
exec-app = $(COMPOSE) exec sima-test

# Run any `php artisan` command. Remaining make args are passed to artisan.
# Usage: make art migrate --force
#        make art topics:create
#        make art chat:index candidates
art:
	$(exec-app) php artisan $(filter-out $@,$(MAKECMDGOALS))

# Alias.
artisan: art

# Run PHPUnit. Remaining make args are passed to phpunit.
# Usage: make test tests/Unit/PromptBuilderTest.php
test:
	$(exec-app) php vendor/bin/phpunit --configuration phpunit.xml $(filter-out $@,$(MAKECMDGOALS))

# Open a shell in the app container.
shell:
	$(exec-app) sh

# Show container logs.
logs:
	$(COMPOSE) logs -f sima-test

# Start the dev stack.
up:
	$(COMPOSE) up -d

# Stop the dev stack.
down:
	$(COMPOSE) down

# Rebuild chat corpus.
index:
	$(exec-app) php artisan chat:index candidates

# Interactive topic creation.
topic:
	$(exec-app) php artisan topics:create

# Interactive collection creation (writes to config/collections.php).
collection:
	$(exec-app) php artisan collections:create

# Alias.
collections: collection

%:
	@:

# Clear compiled views and app cache.
clear-views:
	$(exec-app) php artisan view:clear
	$(exec-app) php artisan cache:clear


# Production commands
COMPOSE_PROD := docker compose -f docker-compose.prod.yml
exec-prod = $(COMPOSE_PROD) exec sima-app

# Deploy the current commit to the live clone and verify it.
deploy:
	./scripts/deploy.sh

# Start production stack
up-prod:
	$(COMPOSE_PROD) up -d --build

# Stop production stack
down-prod:
	$(COMPOSE_PROD) down

# Restart production stack
restart-prod:
	$(COMPOSE_PROD) restart

# Show production logs
logs-prod:
	$(COMPOSE_PROD) logs -f

# Run artisan in production
art-prod:
	$(exec-prod) php artisan $(filter-out $@,$(MAKECMDGOALS))

# Check production health
health-prod:
	$(COMPOSE_PROD) ps

# Build production image
build-prod:
	docker build -f Dockerfile.prod -t sima-app:latest .

# Run horizon dashboard
horizon-prod:
	$(exec-prod) php artisan horizon

# Clear production cache
clear-prod:
	$(exec-prod) php artisan view:clear
	$(exec-prod) php artisan cache:clear
	$(exec-prod) php artisan config:clear
	$(exec-prod) php artisan route:clear