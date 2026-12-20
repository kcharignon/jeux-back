# Interface unique du projet (ADR 0010) : tout tourne dans Docker, rien sur l'hote.
# Prerequis de la machine : `docker compose` et `make`. `make help` liste les commandes.

SHELL := /bin/bash
.DEFAULT_GOAL := help

# Les fichiers crees dans les conteneurs appartiennent a l'utilisateur de la machine.
export DOCKER_UID ?= $(shell id -u)
export DOCKER_GID ?= $(shell id -g)

COMPOSE := docker compose
# En CI (variable CI definie) il n'y a pas de terminal : `-T`.
EXEC    := $(COMPOSE) exec $(if $(CI),-T,)
PHP     := $(EXEC) php
CONSOLE := $(PHP) php bin/console

.PHONY: help build install start stop restart sh logs ps test test-fast test-couverture couverture-cliquet \
        quality phpstan deptrac lint audit migrate db-test-prepare

help: ## Liste les commandes
	@grep -hE '^[a-zA-Z_-]+:.*## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*## "}; {printf "  \033[36m%-20s\033[0m %s\n", $$1, $$2}'

# --------------------------------------------------------------------- environnement

build: ## Construit l'image de developpement
	$(COMPOSE) build

install: build ## Premiere installation : image, dependances PHP (puis `make start`)
	$(COMPOSE) run --rm --no-deps php composer install --no-interaction --prefer-dist

start: ## Demarre l'API et la base (ports hauts, voir README)
	$(COMPOSE) up -d --wait

stop: ## Arrete les conteneurs du projet (la base est conservee)
	$(COMPOSE) down

restart: stop start ## Redemarre les conteneurs du projet

sh: ## Ouvre un shell dans le conteneur php
	$(COMPOSE) exec php bash

logs: ## Suit les journaux
	$(COMPOSE) logs -f --tail=100

ps: ## Etat des conteneurs du projet
	$(COMPOSE) ps

# --------------------------------------------------------------------- base de donnees

migrate: start ## Applique les migrations sur la base de developpement
	$(CONSOLE) doctrine:migrations:migrate --no-interaction

db-test-prepare: start ## Cree la base de test jetable et son schema
	$(CONSOLE) --env=test doctrine:database:create --if-not-exists --no-interaction
	$(CONSOLE) --env=test doctrine:migrations:migrate --no-interaction --allow-no-migration

# --------------------------------------------------------------------- tests

test: db-test-prepare ## Suite complete, en serie (reference)
	$(PHP) vendor/bin/phpunit

test-fast: db-test-prepare ## Suite complete en parallele (une base par processus)
	$(PHP) vendor/bin/paratest --processes=4

test-couverture: db-test-prepare ## Suite avec couverture, puis verifie le cliquet
	$(PHP) php -d pcov.enabled=1 vendor/bin/phpunit --coverage-clover=var/coverage/clover.xml
	$(PHP) php bin/couverture-cliquet var/coverage/clover.xml

couverture-cliquet: ## Releve le seuil de couverture au niveau actuel (il ne baisse jamais)
	$(PHP) php bin/couverture-cliquet var/coverage/clover.xml --relever

# --------------------------------------------------------------------- qualite

lint: start ## Valide composer, la configuration et le conteneur de services
	$(PHP) composer validate --strict --no-check-publish
	$(CONSOLE) lint:yaml config
	$(CONSOLE) lint:container

phpstan: start ## Analyse statique (niveau max, sans baseline)
	$(PHP) vendor/bin/phpstan analyse --memory-limit=1G

deptrac: start ## Regles d'architecture (couches, contextes, interdits)
	$(PHP) vendor/bin/deptrac analyse --config-file=deptrac.yaml --no-progress --fail-on-uncovered
	$(PHP) vendor/bin/deptrac analyse --config-file=deptrac-contextes.yaml --no-progress

quality: lint phpstan deptrac ## Tout le controle qualite (analyse statique, architecture, configuration)

audit: start ## Vulnerabilites connues des dependances
	$(PHP) composer audit
