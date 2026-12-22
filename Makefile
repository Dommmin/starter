SHELL := /bin/sh
.DEFAULT_GOAL := help
.NOTPARALLEL:
export LOCAL_UID := $(shell id -u)
export LOCAL_GID := $(shell id -g)
# Database engine from .env (DB_CONNECTION=mysql|pgsql, default mysql as in
# .env.example). Its Compose profile has the same name; it is merged with
# COMPOSE_PROFILES from .env (e.g. clamav), because an explicit --profile
# would replace them.
comma := ,
DB_ENGINE := $(or $(shell sed -n 's/^DB_CONNECTION=//p' .env 2>/dev/null | tail -n 1),mysql)
DB_SERVICE := $(if $(filter pgsql,$(DB_ENGINE)),postgres,mysql)
DOTENV_PROFILES := $(shell sed -n 's/^COMPOSE_PROFILES=//p' .env 2>/dev/null | tail -n 1)
export COMPOSE_PROFILES := $(DB_ENGINE)$(if $(DOTENV_PROFILES),$(comma)$(DOTENV_PROFILES))
COMPOSE := docker compose
E2E_COMPOSE := $(COMPOSE) -f compose.yaml -f compose.e2e.yaml --profile e2e --profile $(DB_ENGINE)
# One-off artisan with the E2E database and Redis prefixes of the app
# service in compose.e2e.yaml, but APP_ENV=local for the local-only commands.
E2E_RUN := $(E2E_COMPOSE) run --rm --no-deps -e APP_ENV=local -e E2E_PASSWORD app
RUN := $(COMPOSE) run --rm --no-deps app
# Recreated containers can swap addresses; nginx resolves `app` only on (re)load.
RELOAD_WEB = $(COMPOSE) exec -T web nginx -s reload
ARGS ?=
# `make e2e SET=forma` seeds that demo set (config/demo.php) instead of the
# suite's data and runs only the demo specs, which need no accounts.
SET ?=
ifeq ($(SET),)
E2E_SEED = $(E2E_RUN) php artisan migrate:fresh --force --no-interaction \
	&& $(E2E_RUN) php artisan cache:clear --no-interaction \
	&& $(E2E_RUN) php artisan app:e2e-prepare --client-host=playwright --no-interaction
E2E_SPECS =
else
E2E_SET_RUN = $(E2E_COMPOSE) run --rm --no-deps -e APP_ENV=local -e E2E_PASSWORD -e DEMO_SEEDER=$(SET) app
E2E_SEED = $(E2E_SET_RUN) php artisan cache:clear --no-interaction \
	&& $(E2E_SET_RUN) php artisan migrate:fresh --force --seed --no-interaction \
	&& $(E2E_SET_RUN) php artisan app:e2e-prepare --accounts-only $(E2E_ADMIN_ARGS) --no-interaction \
	&& $(E2E_SET_RUN) php artisan cache:clear --no-interaction
E2E_SPECS = demo-set.spec.ts demo-screens.spec.ts demo-panel.spec.ts --project=chromium --no-deps
endif
ifeq ($(DB_ENGINE),pgsql)
E2E_CREATE_DATABASE = $(COMPOSE) exec -T postgres sh -c 'psql -U "$$POSTGRES_USER" -d "$${POSTGRES_DB}_e2e" -tAc "SELECT 1" >/dev/null 2>&1 || createdb -U "$$POSTGRES_USER" "$${POSTGRES_DB}_e2e"'
DB_CONSOLE = exec psql -U "$$POSTGRES_USER" -d "$$POSTGRES_DB"
else
E2E_CREATE_DATABASE = $(COMPOSE) exec -T mysql sh -c '$(MYSQL_ROOT) -e "CREATE DATABASE IF NOT EXISTS \`$${MYSQL_DATABASE}_e2e\`; GRANT ALL PRIVILEGES ON \`$${MYSQL_DATABASE}_e2e\`.* TO \`$$MYSQL_USER\`@\`%\`;"'
DB_CONSOLE = MYSQL_PWD="$$MYSQL_PASSWORD" exec mysql -u"$$MYSQL_USER" "$$MYSQL_DATABASE"
endif
SERVICE ?=
CONFIRM ?=
TEST_PROCESSES ?= 4
PGSQL_TEST_DATABASE ?= starter_testing
MYSQL_TEST_DATABASE ?= starter_testing
PGSQL_COMPOSE := $(COMPOSE) --profile pgsql
MYSQL_COMPOSE := $(COMPOSE) --profile mysql
# Root-only statements in the mysql container (database + grant for the app user).
MYSQL_ROOT = MYSQL_PWD="$$MYSQL_ROOT_PASSWORD" mysql -uroot

.PHONY: help env local-guard setup seed fresh up down stop restart build deps hooks hook-check logs ps doctor test test-parallel test-pgsql test-mysql test-setup generator-smoke check assets artisan composer npm shell db config backup restore-drill e2e init-project

help: ## Lista komend
	@awk 'BEGIN {FS = ":.*## "} /^[a-z-]+:.*## / {printf "  make %-12s %s\n", $$1, $$2}' $(MAKEFILE_LIST)

env: ## Utwórz lokalny .env bez nadpisywania istniejącej konfiguracji
	@test -f .env || (umask 077; cp .env.example .env)

local-guard: env
	@grep -qx 'APP_ENV=local' .env || { echo 'Ta komenda wymaga APP_ENV=local w .env'; exit 1; }
	@grep -qx 'DB_HOST=$(DB_SERVICE)' .env || { echo 'Ta komenda wymaga lokalnego DB_HOST=$(DB_SERVICE)'; exit 1; }

setup: local-guard ## Pierwsza instalacja: obraz, zależności, klucz, migracje, dane demo, start
	$(COMPOSE) build app
	$(MAKE) deps
	$(COMPOSE) up -d --wait $(DB_SERVICE) redis mailpit
	$(RUN) sh -ec 'php artisan config:clear; if ! grep -Eq "^APP_KEY=.+" .env; then php artisan key:generate --no-interaction; fi; php artisan migrate --no-interaction; if [ ! -L public/storage ] && [ ! -e public/storage ]; then php artisan storage:link --no-interaction; fi; php artisan db:seed --no-interaction'
	$(MAKE) up

seed: local-guard ## Dane demo (idempotentnie, tylko APP_ENV=local)
	$(COMPOSE) up -d --wait $(DB_SERVICE) redis
	$(RUN) php artisan db:seed --no-interaction

fresh: local-guard ## Usuń lokalną bazę i odtwórz ją z danymi demo (pyta o potwierdzenie; CONFIRM=1 pomija)
	@echo "make fresh usunie WSZYSTKIE tabele i dane lokalnej bazy $(DB_ENGINE) projektu '$$(grep -E '^COMPOSE_PROJECT_NAME=' .env | cut -d= -f2)' (konta, treści, media w bazie, audit log) i wgra dane demo."
	@if [ "$(CONFIRM)" != "1" ]; then printf 'Kontynuować? [y/N] '; read answer; case "$$answer" in y|Y|yes|tak) ;; *) echo 'Przerwano, baza bez zmian.'; exit 1;; esac; fi
	$(COMPOSE) up -d --wait $(DB_SERVICE) redis
	$(RUN) php artisan migrate:fresh --seed --no-interaction

deps: env ## Instaluj dokładnie zależności z lockfile (również po git pull)
	$(COMPOSE) stop vite queue scheduler web app
	$(RUN) composer install --no-interaction --prefer-dist
	$(RUN) npm ci

hooks: env ## Włącz wersjonowane hooki Git; wymagany jest hostowy gitleaks
	@test -x .githooks/pre-commit && test -x .githooks/commit-msg
	@git config core.hooksPath .githooks
	@command -v gitleaks >/dev/null || { echo 'Zainstaluj gitleaks, aby lokalny pre-commit mógł skanować sekrety.'; exit 1; }

hook-check: env ## Zweryfikuj instalację hooków i konfigurację Lefthook
	@test "$$(git config --get core.hooksPath)" = .githooks
	@if $(RUN) sh -ec 'message_file=$$(mktemp); trap "rm -f $$message_file" EXIT; printf "%s\\n" "niepoprawna wiadomosc" > "$$message_file"; npx lefthook run commit-msg "$$message_file"' >/dev/null 2>&1; then echo 'commit-msg powinien odrzucić niepoprawną wiadomość'; exit 1; fi

up: env ## Uruchom wszystkie usługi i poczekaj na gotowość
	$(COMPOSE) up -d --wait --wait-timeout 180

down: ## Usuń kontenery i sieć, zachowaj dane oraz zależności
	$(COMPOSE) down --remove-orphans
	@rm -f public/hot

stop: ## Zatrzymaj usługi, zachowaj kontenery i dane
	$(COMPOSE) stop
	@rm -f public/hot

restart: ## Odtwórz usługi po zmianie konfiguracji lub kodu workera
	$(MAKE) down
	$(MAKE) up

build: env ## Przebuduj obraz developerski z aktualnymi obrazami bazowymi
	$(COMPOSE) build --pull app

logs: ## Logi wszystkich usług lub SERVICE=queue
	$(COMPOSE) logs --tail=100 -f $(SERVICE)

ps: ## Stan usług
	$(COMPOSE) ps -a

doctor: ## Sprawdź konfigurację, runtime, DB, Redis, HTTP i Vite
	$(COMPOSE) config --quiet
	$(COMPOSE) exec --user www-data app node scripts/dev-doctor.mjs

test: ## Testy Pest; opcjonalnie ARGS='--filter=nazwa'
	$(RUN) php artisan test --compact $(ARGS)

test-parallel: ## Równoległe testy Pest; TEST_PROCESSES=4 domyślnie
	$(RUN) php artisan test --compact --parallel --processes=$(TEST_PROCESSES) $(ARGS)

test-pgsql: local-guard ## Pest na PostgreSQL z compose w osobnej bazie PGSQL_TEST_DATABASE (starter_testing); opcjonalnie ARGS
	@case "$(PGSQL_TEST_DATABASE)" in *[!a-z0-9_]*|'') echo 'PGSQL_TEST_DATABASE: dozwolone tylko [a-z0-9_]'; exit 1;; esac
	$(PGSQL_COMPOSE) up -d --wait postgres
	@$(PGSQL_COMPOSE) exec -T -e TEST_DB=$(PGSQL_TEST_DATABASE) postgres sh -ec '\
		if [ "$$TEST_DB" = "$$POSTGRES_DB" ]; then echo "Baza testowa nie może być bazą aplikacji ($$POSTGRES_DB)"; exit 1; fi; \
		psql -U "$$POSTGRES_USER" -d "$$POSTGRES_DB" -tAc "SELECT 1 FROM pg_database WHERE datname = '"'"'$$TEST_DB'"'"'" | grep -qx 1 \
		|| createdb -U "$$POSTGRES_USER" "$$TEST_DB"'
	@DB_USERNAME="$$($(PGSQL_COMPOSE) exec -T postgres printenv POSTGRES_USER)" \
	DB_PASSWORD="$$($(PGSQL_COMPOSE) exec -T postgres printenv POSTGRES_PASSWORD)"; export DB_USERNAME DB_PASSWORD; \
	$(PGSQL_COMPOSE) run --rm --no-deps -e DB_CONNECTION=pgsql -e DB_HOST=postgres -e DB_PORT=5432 \
		-e DB_DATABASE=$(PGSQL_TEST_DATABASE) -e DB_URL= -e DB_USERNAME -e DB_PASSWORD \
		app php artisan test --compact $(ARGS)

test-mysql: local-guard ## Pest na MySQL z compose w osobnej bazie MYSQL_TEST_DATABASE (starter_testing); opcjonalnie ARGS
	@case "$(MYSQL_TEST_DATABASE)" in *[!a-z0-9_]*|'') echo 'MYSQL_TEST_DATABASE: dozwolone tylko [a-z0-9_]'; exit 1;; esac
	$(MYSQL_COMPOSE) up -d --wait mysql
	@$(MYSQL_COMPOSE) exec -T -e TEST_DB=$(MYSQL_TEST_DATABASE) mysql sh -ec '\
		if [ "$$TEST_DB" = "$$MYSQL_DATABASE" ]; then echo "Baza testowa nie może być bazą aplikacji ($$MYSQL_DATABASE)"; exit 1; fi; \
		$(MYSQL_ROOT) -e "CREATE DATABASE IF NOT EXISTS \`$$TEST_DB\`; GRANT ALL PRIVILEGES ON \`$$TEST_DB\`.* TO \`$$MYSQL_USER\`@\`%\`;"'
	@DB_USERNAME="$$($(MYSQL_COMPOSE) exec -T mysql printenv MYSQL_USER)" \
	DB_PASSWORD="$$($(MYSQL_COMPOSE) exec -T mysql printenv MYSQL_PASSWORD)"; export DB_USERNAME DB_PASSWORD; \
	$(MYSQL_COMPOSE) run --rm --no-deps -e DB_CONNECTION=mysql -e DB_HOST=mysql -e DB_PORT=3306 \
		-e DB_DATABASE=$(MYSQL_TEST_DATABASE) -e DB_URL= -e DB_USERNAME -e DB_PASSWORD \
		app php artisan test --compact $(ARGS)

test-setup: ## Testy bootstrappingu i ochrony konfiguracji
	$(RUN) node --test scripts/dev-environment.test.mjs scripts/starter-sync.test.mjs scripts/registration-routes.test.mjs

generator-smoke: ## Smoke generatora CRUD w tymczasowej kopii repo (bez zmian w drzewie roboczym)
	$(RUN) sh scripts/generator-smoke.sh

check: ## Pełne istniejące kontrole jakości projektu
	$(RUN) composer ci:check

assets: ## Zbuduj assety klienta i SSR
	$(COMPOSE) stop vite
	@rm -f public/hot
	$(RUN) npm run build:ssr

e2e: env ## E2E Playwright na buildzie produkcyjnym + SSR, APP_ENV=e2e (zatrzymuje Vite); ARGS='--grep nazwa', SET=forma: tylko zestaw demo
	$(COMPOSE) stop vite
	@rm -f public/hot
	$(RUN) npm run build:ssr
	$(E2E_COMPOSE) up -d --wait --wait-timeout 180 web queue ssr playwright
	$(RELOAD_WEB)
	@E2E_PASSWORD="$${E2E_PASSWORD:-$$(od -An -tx1 -N18 /dev/urandom | tr -d ' \n')}"; export E2E_PASSWORD; \
	$(E2E_CREATE_DATABASE) \
	&& $(E2E_SEED) \
	&& $(E2E_COMPOSE) exec -T -e E2E_PASSWORD -e E2E_PANEL_VIEWPORT -e E2E_DEMO_SET=$(SET) playwright npx playwright test $(E2E_SPECS) $(ARGS); \
	status=$$?; $(E2E_COMPOSE) rm --stop --force ssr playwright; \
	$(COMPOSE) up -d --wait --wait-timeout 180 web queue; $(RELOAD_WEB); \
	echo 'Usługi wróciły do APP_ENV=local; serwer Vite dev pozostaje zatrzymany (`make up`).'; exit $$status

init-project: env ## Start nowego projektu: marka, języki, admin, demo; ARGS='--dry-run' (local)
	$(COMPOSE) up -d --wait $(DB_SERVICE) redis
	$(RUN) php artisan app:init-project $(ARGS)

artisan: ## Artisan, np. ARGS='migrate:status'
	$(RUN) php artisan $(ARGS)

composer: ## Composer, np. ARGS='show --direct'
	$(RUN) composer $(ARGS)

npm: ## npm, np. ARGS='run types:check'
	$(RUN) npm $(ARGS)

shell: ## Bash w kontenerze jako użytkownik aplikacji
	$(RUN) bash

db: ## Konsola bazy danych z DB_CONNECTION (bez publikowania portu DB)
	$(COMPOSE) exec $(DB_SERVICE) sh -c '$(DB_CONSOLE)'

config: env ## Sprawdź poprawność Compose bez wypisywania sekretów
	$(COMPOSE) config --quiet

backup: env ## Lokalny backup DB + storage do ./.backups (manifest SHA-256, rotacja BACKUP_KEEP)
	@mkdir -p .backups
	$(COMPOSE) --profile ops --profile $(DB_ENGINE) run --rm backup-$(DB_ENGINE) /opt/backup/backup.sh

restore-drill: env ## Próba odtworzenia ostatniego backupu do tymczasowej bazy (weryfikacja + czas)
	$(COMPOSE) --profile ops --profile $(DB_ENGINE) run --rm backup-$(DB_ENGINE) /opt/backup/restore.sh --drill $(ARGS)
