# jeux-back

Back PHP de **Soirée jeux** (`https://soiree-jeux.kantin.eu`) : API JSON et serveur temps réel WebSocket pour jouer à des jeux de société en ligne entre proches. Le front est dans le dépôt frère `jeux-front`.

**État : squelette (JB-003), socle `Shared` (JB-004), joueurs par uuid (JB-005) et salles (JB-006) posés : les 8 routes du contrat existent, dont le changement de pseudo même en salle (JB-013) (`make openapi-check` est complet), le front peut être testé contre le vrai back sur `http://localhost:18080`.** Le contrat de l'API est déjà écrit : [`docs/api/openapi.json`](docs/api/openapi.json). Guide d'architecture : [`CLAUDE.md`](CLAUDE.md). Décisions : [`docs/adr/`](docs/adr/). Ordre des tickets : [`docs/roadmap.md`](docs/roadmap.md).

## Démarrer en cinq commandes

Prérequis de la machine : **Docker (avec `docker compose`) et `make`**, rien d'autre (ni PHP, ni Composer).

```bash
make install        # construit l'image et installe les dépendances PHP
make start          # démarre l'API et la base de données (et crée les tables au besoin)
make test           # tests (crée la base de test jetable)
make quality        # analyse statique, règles d'architecture, configuration
make help           # toutes les commandes
```

Pour voir que ça tourne : `curl -i http://localhost:18080/api/v1/health` répond `204`. `make sh` ouvre un shell dans le conteneur.

**Pour le front, sans attendre le back** : `make mock` lance un faux serveur qui répond d'après le contrat sur `http://localhost:18082` (réponses d'exemple ; `Prefer: code=409` provoque une erreur). `make stop` l'arrête.

## Pile (ADR 0010)

| Élément | Version | Remarque |
|---|---|---|
| Symfony | 8.2.* (8.2.2) | une seule mineure, contrainte dans `composer.json` |
| PHP | 8.5.14 | pas 8.6 pour l'instant : son image n'a pas `pecl`, donc pas de pilote de couverture (`pcov`) ; à reprendre quand c'est possible |
| FrankenPHP | 1.14.2 | serveur HTTP, mode classique (une requête = un contexte propre) |
| PostgreSQL | 18.7 | volume `database-data` |
| PHPUnit / PHPStan / Deptrac | 13 / 2 (niveau max, sans baseline) / 4 | |

## Ports (développement)

Ports **hauts, propres au projet** : les ports 80, 443, 8080 et 8443 sont déjà pris sur la machine du propriétaire, ne jamais les utiliser.

| Service | Port de la machine | Variable pour le changer |
|---|---|---|
| API | 18080 | `API_PORT` |
| Temps réel (WebSocket `/ws`, profil `realtime` : `make realtime`) | 18081 | `REALTIME_PORT` |
| PostgreSQL | 15432 | `DATABASE_PORT` |
| Faux serveur du contrat (`make mock`) | 18082 | `MOCK_PORT` |

Exemple : `API_PORT=18090 make start`.

## Qualité

- `make test` : suite complète en série (référence). `make test-fast` : en parallèle, une base par processus. `make test-couverture` : avec couverture et **cliquet** (le seuil de `quality/couverture-minimum.txt` ne baisse jamais ; `make couverture-cliquet` le remonte).
- `make quality` : `composer validate`, lint de la configuration et du conteneur, **PHPStan niveau max sans baseline**, **Deptrac** (couches, handlers de lecture et d'écriture séparés, controllers sans repository ni loader, contextes étanches, rien de `src/` ne dépend d'un test).
- Les garde-fous sont **prouvés** : `tests/Architecture/` contient de petits codes qui violent chaque règle et vérifie que l'outil échoue (`fixtures/architecture/`).
- `make openapi-check` (dans `make quality`) : le contrat généré par le code (nelmio) doit être identique à `docs/api/openapi.json`, celui du front ; `make openapi` écrit le contrat du code dans `var/openapi.json` pour le relire.
- `make audit` : vulnérabilités connues des dépendances (`composer audit`).

## Si ça ne démarre pas

- **« The command 'docker' could not be found in this WSL 2 distro »** : Docker Desktop est arrêté ou son intégration WSL est coupée (Settings → Resources → WSL integration). Le démarrer, puis relancer.
- **« port is already allocated »** : un autre programme tient le port. Changer le port (`API_PORT=18090 make start`), ne **jamais** arrêter un conteneur qui n'est pas de ce projet.
- **Fichiers qui appartiennent à `root`** : le conteneur tourne avec votre identifiant (`DOCKER_UID`, par défaut `id -u`). Si l'image a été construite avec un autre : `make build` puis `make restart`.
- **Tout remettre à zéro (efface la base de développement)** : `docker compose down -v` puis `make install`.
- Plus de détails : `.claude/skills/jeux-dev/references/environnement-dev.md`.

## Reprendre le travail

1. Lire `CLAUDE.md` puis `docs/roadmap.md`.
2. Ticket suivant : `docs/tickets/` (JB-007 : serveur temps réel).
