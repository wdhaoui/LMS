# Executables (local)
DOCKER_COMP = docker compose

# Docker containers
PHP_CONT = $(DOCKER_COMP) exec -u www-data php

# Executables
PHP      = $(PHP_CONT) php
COMPOSER = $(PHP_CONT) composer
NPM      = $(PHP_CONT) npm
SYMFONY  = $(PHP) bin/console
MYSQL    = $(DOCKER_COMP) exec -e MYSQL_PWD=claroline database mysql -uclaroline claroline

# Misc
.DEFAULT_GOAL = help
.PHONY        : help setup build start stop restart ps logs bash database install init admin update reset fixtures fixtures-reset reinstall sf cc theme tasks worker

## —— 🎓 🐳 Claroline LMS 🐳 🎓 ————————————————————————————————————————————————
help: ## Affiche cette aide
	@grep -hE '(^[a-zA-Z0-9\./_-]+:.*?##.*$$)|(^##)' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}{printf "\033[32m%-16s\033[0m %s\n", $$1, $$2}' | sed -e 's/\[32m##/[33m/'

setup: install init start ## Première installation complète (install + init + start)
	@echo "Claroline : http://localhost:8000 (admin / admin)"

## —— Docker 🐳 ————————————————————————————————————————————————————————————————
build: ## Reconstruit les images Docker
	@$(DOCKER_COMP) build --pull --no-cache

start: ## Démarre les containers et attend que l'interface soit compilée
	@[ -e node_modules/.bin/webpack-dev-server ] && [ -e vendor/autoload.php ] || { echo "Dépendances absentes. Première installation : make setup (ou make install si la base existe déjà)"; exit 1; }
	@$(DOCKER_COMP) up --detach --wait

stop: ## Arrête les containers (les données sont conservées)
	@$(DOCKER_COMP) down --remove-orphans

restart: stop start ## Redémarre les containers

ps: ## Affiche l'état des containers
	@$(DOCKER_COMP) ps --all

logs: ## Affiche les logs de tous les containers
	@$(DOCKER_COMP) logs --tail=50 --follow

bash: ## Ouvre un terminal dans le container php
	@$(PHP_CONT) bash

database: ## Ouvre un client MySQL sur la base claroline
	@$(MYSQL)

## —— Installation 📦 ——————————————————————————————————————————————————————————
install: ## Installe les dépendances composer et npm
	@$(DOCKER_COMP) up --detach --wait php database redis mailpit
	@$(PHP_CONT) sh -c '[ -f files/config/platform_options.json ] || cp docker/platform_options.json files/config/'
	@$(PHP_CONT) sh -c '[ -e public/data ] || ln -s ../files/data public/data'
	@$(COMPOSER) install
	@$(NPM) install --no-save --legacy-peer-deps --no-audit --no-fund

init: ## Installe la plateforme (base de données, thèmes) et crée l'admin
	@$(DOCKER_COMP) stop worker
	@# Le worker crée cette table s'il démarre avant l'installation, ce qui la ferait échouer
	@tables=$$($(MYSQL) -N -e "SHOW TABLES LIKE 'claro_user'") || exit 1; \
		[ -n "$$tables" ] || $(MYSQL) -e "DROP TABLE IF EXISTS messenger_messages"
	@$(SYMFONY) claroline:install -v
	@admin=$$($(MYSQL) -N -e "SELECT id FROM claro_user WHERE username = 'admin'") || exit 1; \
		[ -n "$$admin" ] || $(MAKE) --no-print-directory admin
	@$(DOCKER_COMP) up --detach worker

admin: ## Crée l'utilisateur admin / admin
	@$(SYMFONY) claroline:user:create -a Admin Claroline admin admin admin@example.com

update: install ## Met à jour les dépendances et la plateforme (après un git pull)
	@$(SYMFONY) claroline:update -v

reset: ## ⚠️  SUPPRIME la base de données et réinstalle la plateforme
	@printf "Toutes les données seront supprimées. Continuer ? [y/N] " && read answer && [ "$$answer" = y ]
	@$(DOCKER_COMP) stop worker
	@$(SYMFONY) doctrine:database:drop --force --if-exists
	@$(SYMFONY) doctrine:database:create
	@$(MAKE) --no-print-directory init start

reinstall: reset fixtures ## ⚠️  SUPPRIME la base de données, réinstalle la plateforme et charge le cours de démo

## —— Données de démo 📚 ———————————————————————————————————————————————————————
fixtures: ## Charge le cours PHP, son examen et le compte étudiant (sans rien supprimer)
	@$(SYMFONY) claroline:fixtures:load

fixtures-reset: ## ⚠️  SUPPRIME le cours PHP et les résultats des étudiants, puis le recharge
	@printf "Le cours PHP et les résultats associés seront supprimés. Continuer ? [y/N] " && read answer && [ "$$answer" = y ]
	@$(SYMFONY) claroline:fixtures:load --reset

## —— Claroline 🎵 —————————————————————————————————————————————————————————————
sf: ## Lance une commande Symfony, ex : make sf c="debug:router"
	@$(SYMFONY) $(c)

cc: ## Vide le cache
	@$(SYMFONY) cache:clear

theme: ## Recompile les thèmes
	@$(SYMFONY) claroline:theme:build

tasks: ## Exécute les tâches planifiées arrivées à échéance
	@$(SYMFONY) claroline:tasks:execute

worker: ## Redémarre le worker (après une modification PHP)
	@$(DOCKER_COMP) restart worker
