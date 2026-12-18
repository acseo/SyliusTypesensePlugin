.DEFAULT_GOAL := help
SHELL=/bin/bash
# Test application provided by sylius/test-application, configured in tests/TestApplication
TEST_APP_DIR=vendor/sylius/test-application
COMPOSER=symfony composer
# "symfony php" exposes the docker services (DATABASE_URL, TYPESENSE_HOST/PORT…) to the console
CONSOLE=symfony php vendor/bin/console
COMPOSE=docker compose
YARN=yarn


###
### DEVELOPMENT
### ¯¯¯¯¯¯¯¯¯¯¯

install: platform dependencies sylius ## Install the plugin and its test application
.PHONY: install

up: docker.up server.start ## Up the project (start docker, start symfony server)
stop: server.stop docker.stop ## Stop the project (stop docker, stop symfony server)
down: server.stop docker.down ## Down the project (removes docker containers, stop symfony server)
.PHONY: up stop down

reset: ## Stop docker and remove dependencies
	${MAKE} docker.down || true
	rm -rf vendor composer.lock var
.PHONY: reset

dependencies: vendor assets ## Setup the dependencies
.PHONY: dependencies

.php-version: .php-version.dist
	rm -f .php-version
	ln -s .php-version.dist .php-version

php.ini: php.ini.dist
	rm -f php.ini
	ln -s php.ini.dist php.ini

# composer.lock is not versioned (library): resolve with the PHP version of .php-version
vendor: composer.json
	${COMPOSER} update --no-interaction
	touch vendor

assets: ## Install and build the test application front assets
	cd ${TEST_APP_DIR} && ${YARN} install && ${YARN} build
.PHONY: assets

###
### TESTS
### ¯¯¯¯¯

test.all: test.composer test.phpstan test.phpunit test.phpcs test.yaml test.schema test.twig test.container ## Run all tests in once

test.composer: ## Validate composer.json
	${COMPOSER} validate --strict

test.phpstan: ## Run PHPStan
	${COMPOSER} phpstan

test.phpunit: ## Run PHPUnit
	${COMPOSER} phpunit

test.phpmd: ## Run PHPMD
	${COMPOSER} phpmd --exclude Migrations/* src/ ansi

test.phpcs: ## Run PHP CS Fixer in dry-run
	${COMPOSER} run -- phpcs --dry-run -v

test.phpcs.fix: ## Run PHP CS Fixer and fix issues if possible
	${COMPOSER} run -- phpcs -v

test.container: ## Lint the symfony container
	${CONSOLE} lint:container

test.yaml: ## Lint the symfony Yaml files
	${CONSOLE} lint:yaml src/Resources/config tests/TestApplication/config

test.schema: ## Validate the Doctrine mapping and the database schema
	${CONSOLE} doctrine:schema:validate

test.schema.diff: ## Show the SQL needed to sync the database with the mapping
	${CONSOLE} doctrine:schema:update --dump-sql

test.twig: ## Validate Twig templates
	${CONSOLE} lint:twig --no-debug src/Resources/views/

###
### SYLIUS
### ¯¯¯¯¯¯

sylius: sylius.database typesense.create sylius.fixtures sylius.assets messenger.setup ## Install Sylius
.PHONY: sylius

sylius.database: ## Setup the database (the test application has no migrations: schema is created from the mapping)
	${CONSOLE} doctrine:database:drop --if-exists --force
	${CONSOLE} doctrine:database:create --if-not-exists
	${CONSOLE} doctrine:schema:create

typesense.create: ## (Re)create the Typesense collections (products are indexed on the fly by the fixtures)
	${CONSOLE} typesense:create

sylius.fixtures: ## Run the fixtures
	${CONSOLE} sylius:fixtures:load -n default

sylius.assets: ## Install all assets with symlinks
	${CONSOLE} assets:install --symlink
	${CONSOLE} sylius:install:assets
	${CONSOLE} sylius:theme:assets:install --symlink

messenger.setup: ## Setup Messenger transports
	${CONSOLE} messenger:setup-transports

###
### PLATFORM
### ¯¯¯¯¯¯¯¯

platform: .php-version php.ini up ## Setup the platform tools
.PHONY: platform

docker.pull: ## Pull the docker images
	${COMPOSE} pull

docker.up: ## Start the docker containers
	${COMPOSE} up -d
.PHONY: docker.up

docker.stop: ## Stop the docker containers
	${COMPOSE} stop
.PHONY: docker.stop

docker.down: ## Stop and remove the docker containers
	${COMPOSE} down
.PHONY: docker.down

docker.logs: ## Logs the docker containers
	${COMPOSE} logs -f
.PHONY: docker.logs

docker.dc: ARGS=ps
docker.dc: ## Run docker compose command. Use ARGS="" to pass parameters to docker compose.
	${COMPOSE} ${ARGS}
.PHONY: docker.dc

server.start: ## Run the local webserver using Symfony
	symfony local:server:start -d --document-root=${TEST_APP_DIR}/public --passthru=index.php

server.stop: ## Stop the local webserver
	symfony local:server:stop

###
### HELP
### ¯¯¯¯

help: SHELL=/bin/bash
help: ## Dislay this help
	@IFS=$$'\n'; for line in `grep -h -E '^[a-zA-Z_#-]+:?.*?##.*$$' $(MAKEFILE_LIST)`; do if [ "$${line:0:2}" = "##" ]; then \
	echo $$line | awk 'BEGIN {FS = "## "}; {printf "\033[33m    %s\033[0m\n", $$2}'; else \
	echo $$line | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-30s\033[0m%s\n", $$1, $$2}'; fi; \
	done; unset IFS;
.PHONY: help
