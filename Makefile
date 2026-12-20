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
        quality phpstan deptrac lint audit migrate db-test-prepare openapi openapi-check mots-verifier mock

help: ## Liste les commandes
	@grep -hE '^[a-zA-Z_-]+:.*## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*## "}; {printf "  \033[36m%-20s\033[0m %s\n", $$1, $$2}'

# --------------------------------------------------------------------- environnement

build: ## Construit l'image de developpement
	$(COMPOSE) build

install: build ## Premiere installation : image, dependances PHP (puis `make start`)
	$(COMPOSE) run --rm --no-deps php composer install --no-interaction --prefer-dist

start: ## Demarre l'API et la base, et met la base a jour (ports hauts, voir README)
	$(COMPOSE) up -d --wait
	$(CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration

stop: ## Arrete les conteneurs du projet, faux serveur compris (la base est conservee)
	$(COMPOSE) --profile '*' down

realtime: ## Demarre le serveur temps reel (WebSocket) sur ws://localhost:18081/ws (`make stop` l'arrete)
	$(COMPOSE) --profile realtime up -d --wait realtime
	@echo "Temps reel pret : ws://localhost:$${REALTIME_PORT:-18081}/ws (verification : http://localhost:$${REALTIME_PORT:-18081}/sante)"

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

quality: lint phpstan deptrac openapi-check mots-verifier ## Tout le controle qualite (analyse statique, architecture, configuration, contrat)

audit: start ## Vulnerabilites connues des dependances
	$(PHP) composer audit

# --------------------------------------------------------------------- contrat de l'API

# `--complet` : toutes les routes du contrat sont codees (depuis JB-006), plus rien ne doit manquer. Une route ajoutee au
# contrat avant son code se verifie en posant `OPENAPI_MODE=` (vide : elle est annoncee, pas refusee).
OPENAPI_MODE ?= --complet

openapi: start ## Genere le contrat depuis le code (var/openapi.json), sans toucher a docs/api/openapi.json
	$(COMPOSE) exec -T php php bin/console nelmio:apidoc:dump --format=json > var/openapi.json

openapi-check: openapi ## Le contrat genere par le code est identique a docs/api/openapi.json (celui du front)
	$(PHP) php bin/contrat-verifier var/openapi.json docs/api/openapi.json $(OPENAPI_MODE)

mots-verifier: start ## Le fichier de mots de « Dessine des mots » est conforme (20 000 mots, alphabet, doublons, poids)
	$(CONSOLE) app:mots:verifier

mock: ## Faux serveur d'apres le contrat sur http://localhost:18082, sans le back (`make stop` l'arrete)
	$(COMPOSE) --profile mock up -d --wait mock
	@echo "Faux serveur pret : http://localhost:$${MOCK_PORT:-18082}/api/v1/health (reponses d'exemple du contrat)"
