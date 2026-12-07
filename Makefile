# Smart Home — common project commands. Run `make` (or `make help`) for the list.
# Everything runs in Docker; on Linux the host-network override for the worker (mDNS) is added automatically.

ifeq ($(shell uname -s),Linux)
COMPOSE := docker compose -f docker-compose.yml -f docker-compose.linux.yml
else
COMPOSE := docker compose
endif

EXEC        := $(COMPOSE) exec app
ARTISAN     := $(EXEC) php artisan
FAKE_ID        ?= clock-f4k3
FAKE_SWITCH_ID ?= switch-f4k3
CHANNELS       ?= 2

# Simulator containers (tools/fake-clock): $(call fake_run,<container>,<args>) / $(call fake_ip,<container>)
fake_run = docker run -d --name $(1) --network smarthome_default -v "$(CURDIR)/tools/fake-clock:/app:ro" \
	node:22-alpine node /app/fake-clock.mjs --port 80 $(2)
fake_ip  = docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}' $(1)

.DEFAULT_GOAL := help
.PHONY: help setup env up down stop restart build ps logs worker-restart worker-logs shell tinker \
        migrate migrate-fresh rollback seed artisan composer test pint pint-test check \
        discover alarms-sync settings-sync prune psql \
        fake-clock fake-clock-ip fake-clock-logs fake-clock-stop \
        fake-switch fake-switch-ip fake-switch-logs fake-switch-stop fake-switch-toggle frontend

help: ## Show this help
	@grep -hE '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-20s\033[0m %s\n", $$1, $$2}'

## ---- Setup -----------------------------------------------------------------

env: ## Create backend/.env from .env.example if missing
	@test -f backend/.env || (cp backend/.env.example backend/.env && echo "Created backend/.env — set the REVERB_* secrets")

setup: env build ## First-time setup: .env, build, start, app key, migrate
	@grep -qE '^APP_KEY=.+' backend/.env || $(ARTISAN) key:generate
	$(ARTISAN) migrate --force

## ---- Stack -----------------------------------------------------------------

up: ## Start the stack in the background
	$(COMPOSE) up -d

build: ## Build (or rebuild) the images and start the stack
	$(COMPOSE) up -d --build

down: ## Stop and remove the containers (keeps the DB volume)
	$(COMPOSE) down

stop: ## Stop the containers without removing them
	$(COMPOSE) stop

restart: ## Restart all containers
	$(COMPOSE) restart

ps: ## Show container status
	$(COMPOSE) ps

logs: ## Follow all logs (s=<service> for one, e.g. make logs s=app)
	$(COMPOSE) logs -f $(s)

worker-restart: ## Restart the worker (needed after listener/job/command changes)
	$(COMPOSE) restart worker

worker-logs: ## Follow listener / queue / scheduler output
	$(COMPOSE) logs -f worker

shell: ## Open a shell in the app container
	$(EXEC) sh

tinker: ## Open Laravel Tinker
	$(ARTISAN) tinker

psql: ## Open psql on the dev database
	$(COMPOSE) exec db psql -U smarthome -d smarthome

## ---- Database --------------------------------------------------------------

migrate: ## Run pending migrations
	$(ARTISAN) migrate

migrate-fresh: ## Drop all tables and re-run migrations (destroys dev data)
	$(ARTISAN) migrate:fresh

rollback: ## Roll back the last migration batch
	$(ARTISAN) migrate:rollback

seed: ## Run the database seeders
	$(ARTISAN) db:seed

prune: ## Prune old readings (history retention)
	$(ARTISAN) model:prune --model="App\Models\Reading"

## ---- Code quality ----------------------------------------------------------

test: ## Run the test suite (f=<filter>, e.g. make test f=PairingTest)
	$(ARTISAN) test $(if $(f),--filter=$(f))

pint: ## Fix code style
	$(EXEC) vendor/bin/pint

pint-test: ## Check code style without changing files
	$(EXEC) vendor/bin/pint --test

check: pint-test test ## Style check + tests (run before committing)

## ---- Passthrough -----------------------------------------------------------

artisan: ## Run any artisan command (c="route:list")
	$(ARTISAN) $(c)

composer: ## Run any composer command (c="require foo/bar")
	$(EXEC) composer $(c)

## ---- Devices ---------------------------------------------------------------

discover: ## Scan the LAN for clocks (subnet=192.168.1.0/24 optional)
	$(ARTISAN) devices:discover $(if $(subnet),--subnet=$(subnet))

alarms-sync: ## Push pending alarm changes to online clocks
	$(ARTISAN) alarms:sync --all

settings-sync: ## Push pending settings to online clocks
	$(ARTISAN) settings:sync

fake-clock: ## Start the fake clock simulator (FAKE_ID=clock-xxxx optional)
	$(call fake_run,fake-clock,--id $(FAKE_ID))
	@$(call fake_ip,fake-clock)

fake-clock-ip: ## Print the fake clock's IP (add it in the app)
	@$(call fake_ip,fake-clock)

fake-clock-logs: ## Follow the fake clock's logs (pairing code is printed here)
	docker logs -f fake-clock

fake-clock-stop: ## Stop and remove the fake clock
	docker rm -f fake-clock

fake-switch: ## Start a fake light switch board (CHANNELS=2, FAKE_SWITCH_ID=switch-xxxx optional)
	$(call fake_run,fake-switch,--type switch --channels $(CHANNELS) --id $(FAKE_SWITCH_ID))
	@$(call fake_ip,fake-switch)

fake-switch-ip: ## Print the fake switch board's IP (add it in the app)
	@$(call fake_ip,fake-switch)

fake-switch-logs: ## Follow the fake switch board's logs (pairing code is printed here)
	docker logs -f fake-switch

fake-switch-toggle: ## Press the wall switch on a channel (ch=1); the board pushes the change
	@docker exec fake-switch wget -qO- --post-data= http://127.0.0.1/dev/toggle/$(or $(ch),1); echo

fake-switch-stop: ## Stop and remove the fake switch board
	docker rm -f fake-switch

## ---- Frontend --------------------------------------------------------------

frontend: ## Start the Vite dev server on http://localhost:5173
	$(COMPOSE) --profile frontend up -d frontend
