# 0010 — Pile technique et environnement de développement Docker

- **Statut** : Accepted (validé par le propriétaire le 2026-12-19, avec les précisions posées par JB-003 ci-dessous ; le point 5 est confirmé par le spike JB-002 : le temps réel tourne en pur PHP sur la même image, sans extension)
- **Date** : 2026-12-19
- **Liens** : [0002](0002-architecture-hexagonale-cqrs.md), [0003](0003-temps-reel-serveur-autoritaire.md), [0008](0008-tests-et-garde-fous.md), [0009](0009-deploiement-et-hebergement-partage.md), ticket JB-003, `.claude/skills/jeux-dev/references/environnement-dev.md`

## Contexte

Le propriétaire demande « du PHP » avec du WebSocket ; l'architecture (ADR 0002) suppose des bus de messages, un ORM, une injection de dépendances et un outillage de qualité éprouvé. Le dépôt est vide : sans décision écrite sur le framework et sur l'environnement Docker, chaque agent devinerait. Faits de la machine du propriétaire (relevés le 2026-12-19, à re-vérifier) :

- Windows + WSL 2, **Docker Desktop côté Windows** (l'intégration WSL peut être coupée : `docker` répond alors « could not be found in this WSL 2 distro »).
- **Sur l'hôte : ni `php`, ni `composer`, ni `python3`.** `make`, `git`, `gh` sont présents. Node existe (nvm) mais on ne s'en sert pas : tout passe par Docker.
- D'autres projets du propriétaire tournent en local : des **ports bas et courants (80, 443, 8080, 8443) sont probablement déjà pris**.

## Décision

1. **Framework : Symfony**, dernière mineure stable de la branche 8 à la date d'initialisation, **vérifiée à la source** (symfony.com/releases, pas de mémoire), `symfony/*` contraint à **une seule mineure** (`8.x.*` + `extra.symfony.require`). PHP : dernière version stable maintenue à cette date, minimum exigé par la mineure de Symfony choisie. Les deux versions sont écrites dans `README.md` et dans le `Dockerfile` (tag complet, pas de `latest`).
2. **Composants retenus** : Messenger (deux bus, ADR 0002), Doctrine ORM + Migrations sur **PostgreSQL**, Validator, Serializer seulement pour les enveloppes, Security (authentificateur par uuid `Bearer`, ADR 0007), Rate Limiter, Lock, Clock. **Pas de Twig, pas de Mailer, pas de session serveur** : le back ne sert que du JSON et du WebSocket. Un composant de plus se justifie dans le ticket qui l'introduit.
3. **Tout tourne dans Docker, rien sur l'hôte.** Aucune hypothèse d'outil installé sur la machine : PHP, Composer, PHPStan, Deptrac, PHPUnit, les migrations, tout passe par `docker compose exec`. Le seul prérequis de l'hôte est `docker compose` et `make`. Le `Makefile` est **l'unique interface** (`make help` liste tout) : `install`, `start`, `stop`, `sh`, `logs`, `test`, `test-fast`, `quality`, `audit`, `migrate`, `openapi`, `deploy-smoke`.
4. **Services du `compose.yaml` de développement** :
   - `php` : l'API HTTP (sans état), code monté en volume, rechargement automatique.
   - `realtime` : le serveur WebSocket, **même image** que `php`, autre commande (ADR 0003), redémarrage automatique, **mémoire plafonnée** (`mem_limit`) pour reproduire le serveur de production.
   - `database` : PostgreSQL, volume nommé, *healthcheck* ; les autres services attendent qu'il soit sain. Une base de test **séparée et jetable** (`DatabaseTestCase`, ADR 0008) ; en parallèle, une base par processus.
   - Aucun autre service tant qu'un ADR ne le justifie (pas de Redis, ADR 0003 point 4).
5. **Image Docker : un seul `Dockerfile` à étages** (`base`, `dev`, `prod`). Le serveur HTTP de l'API (FrankenPHP ou PHP-FPM derrière un serveur web) **et** le runtime du processus WebSocket sont choisis ensemble : le **spike JB-002 tranche**, car certaines bibliothèques WebSocket PHP exigent leur propre boucle d'événements ou une extension (Swoole) et **ne cohabitent pas avec le mode « worker » d'un serveur applicatif**. **Résultat du spike JB-002 (2026-12-20) : `amphp/websocket-server` ne demande aucune extension, l'API (FrankenPHP, PHP 8.5 ZTS) et le temps réel partagent l'image, seule la commande de démarrage change.** Si la bibliothèque imposait une extension ou un autre binaire, elle serait installée dans l'image commune ; si l'API et le temps réel ne peuvent pas partager un runtime, on garde **un Dockerfile, deux cibles**, et on le note dans cet ADR. Dans tous les cas : utilisateur non-root, paquets système `apt` non épinglés, version de PHP épinglée par tag complet, aucune clé ni secret dans l'image.
6. **Ports de développement : hauts et propres à ce projet** (par exemple 18xxx : API 18080, temps réel 18081, PostgreSQL 15432), **jamais 80, 443, 8080, 8443**, lisibles dans `compose.yaml` via des variables avec valeur par défaut, et listés dans `README.md`. Avant de choisir, vérifier ce qui est déjà pris (`docker ps`, `ss -ltn`) ; ne jamais arrêter un conteneur qui n'est pas à ce projet.
7. **Fichiers créés par le conteneur** : le conteneur tourne avec l'UID de l'hôte (`UID`/`GID` passés en `build args`, défaut 1000) pour que `vendor/`, les clés, les migrations et les baselines générés appartiennent à l'utilisateur. Sinon : `docker compose exec php chown 1000:1000 <fichier>` avant de l'éditer depuis l'hôte.
8. **Configuration** : `.env` versionné ne contient **que des valeurs de développement sans secret** ; `.env.local` et `deploy/.env` sont ignorés ; la liste complète des variables, avec valeur d'exemple, est dans `deploy/.env.example` (ADR 0009). Il n'y a aucune clé de signature à générer (pas de JWT, ADR 0007).
9. **Un seul fichier compose de base + un `compose.override.yaml` de développement** (montages, ports, mémoire). La production a son propre `deploy/compose.yaml` (ADR 0009) : **un changement de variable se fait dans les deux** et `make deploy-smoke` échoue sinon.
10. **Premier démarrage vérifié sur machine neuve** : `make install && make start && make test && make quality` passe, y compris quand 80 et 443 sont occupés (JB-003). Le `README.md` donne ces cinq commandes et la section « si ça ne démarre pas » (Docker Desktop arrêté, intégration WSL coupée, port pris).

## Précisions posées par JB-003 (2026-12-19, versions vérifiées à la source)

- **Symfony 8.2.*** (8.2.2 : symfony.com/releases.json). Attention : la 8.2 n'est **pas** une LTS (maintenance jusqu'en 07/2027) ; la prochaine mineure (8.3, mai 2027) sera une montée à décider, la contrainte de composer.json reste sur une seule mineure.
- **PHP 8.5.14**, pas 8.6 (8.6.1 est sorti le 2026-12-17) : l'image 8.6 n'a pas `pecl`, donc impossible d'y installer `pcov`, le pilote de couverture qui sert au cliquet (ADR 0008). À reprendre dès que `pcov` s'installe sur 8.6 (changer `PHP_VERSION` dans le `Dockerfile`).
- **Serveur HTTP : FrankenPHP 1.14.2 en mode classique** (pas de mode worker : aucun état ne survit entre deux requêtes), image `dunglas/frankenphp` ; il écoute en clair sur le port 8000 du conteneur, la bordure (ADR 0009) fait le TLS. Reste provisoire jusqu'au spike JB-002 (point 5).
- **PostgreSQL 18.7** ; son volume se monte sur `/var/lib/postgresql` (changement de PostgreSQL 18). Bases : `soiree_jeux` (développement), `soiree_jeux_test` (tests en série), `soiree_jeux_test<N>` (une par processus de `make test-fast`, créées par `tests/bootstrap.php`). Chaque test de base tourne dans une transaction annulée (DAMA).
- **Qualité** : PHPUnit 13, PHPStan 2 niveau `max` sans baseline, **Deptrac 4** (`deptrac/deptrac` : le paquet `qossmic/deptrac` est abandonné), Composer 2.11.4. Deux configurations Deptrac : `deptrac.yaml` (couches, handlers, controllers, tests) et `deptrac-contextes.yaml` (contextes étanches) ; le recouvrement de couches ne marche pas dans Deptrac, d'où ce découpage en couches exclusives.
- **Le service `realtime`** existe dans `compose.yaml` (même image, `mem_limit` en développement) mais reste désactivé (profil `realtime`) tant que JB-007 n'a pas écrit le programme.
- **Contrat et faux serveur (JB-004)** : `nelmio/api-doc-bundle` 5.14 avec `zircote/swagger-php` **6.x** (la 7.x déclare obsolètes les attributs `OpenApi\Attributes` que nelmio utilise) ; faux serveur **Prism 5.14.3** (`stoplight/prism`, les 5.15.x plantent au démarrage), profil `mock` de `compose.override.yaml`, port 18082. Messenger sans transport (deux bus synchrones).
- **Pas encore là** : `make deploy-smoke`, `deploy/compose.yaml` et l'image de production réglée (JB-010). L'étage `prod` du `Dockerfile` se construit déjà (utilisateur non-root, dépendances sans dev).

## Conséquences

- Positives : un agent neuf démarre sans rien deviner ; aucune dépendance à l'outillage de l'hôte ; l'environnement de développement ressemble au serveur (mémoire plafonnée, même image).
- Négatives : Docker Desktop doit tourner ; les E/S de fichiers sous WSL sont plus lentes si le dépôt est sur le disque Windows (le garder dans le système de fichiers de WSL) ; le choix commun image / runtime dépend de JB-002.
- Garde-fou : `make deploy-smoke` en CI (cohérence compose de développement et de production), test de démarrage à froid dans JB-003, version de Symfony et de PHP contrôlées par `composer audit` et Dependabot (ADR 0008).

## Alternatives écartées

- **PHP sans framework** (ou micro-framework) : il faudrait réécrire bus, injection, migrations, sécurité, limiteurs ; le propriétaire a déjà l'expérience de Symfony et de la même architecture.
- **Installer PHP et Composer sur l'hôte** : versions qui divergent de la production, et la machine n'a pas ces outils.
- **Laravel** : excellent, mais l'architecture hexagonale et les deux bus de Messenger s'y adaptent moins naturellement, et le propriétaire veut les mêmes pratiques que son autre projet.
