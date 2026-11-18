.PHONY: art test shell logs up down index topic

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

%:
	@:
