.PHONY: all up down help test test-unit test-legacy test-markup test-integration test-browser test-all

all: up

up: ## Docker compose run
	docker compose up --build -d

down: ## Docker compose run
	docker compose down

test: ## Run unit tests (PHPUnit) and legacy scripts
	tests/run.sh unit legacy

test-unit: ## Run PHPUnit unit tests
	tests/run.sh unit

test-legacy: ## Run not yet migrated PHP scripts
	tests/run.sh legacy

test-markup: ## Run static markup checks
	tests/run.sh markup

test-integration: ## Run HTTP/DB smoke tests against a running stand
	tests/run.sh integration

test-browser: ## Run Chromium headless tests
	tests/run.sh browser

test-all: ## Run every test group
	tests/run.sh all

help: ## Display available commands
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-30s\033[0m %s\n", $$1, $$2}'
