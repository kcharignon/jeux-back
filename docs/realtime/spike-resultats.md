# Spike JB-002 : choisir le serveur WebSocket PHP et mesurer la mémoire

**Date** : 2026-12-20. **Décision** : `amphp/websocket-server` 4 (pur PHP, sur `amphp/http-server` 3 et Revolt). **Repli** : Workerman 5. Les chiffres sont des mesures **locales et indicatives** (une exécution par prototype, machine de développement sous WSL 2) : ce qui compte, ce sont les ordres de grandeur et l'ordre entre les candidats. Les prototypes et le client de charge sont dans [`spike/`](spike/) (jetables, hors du code du produit).

## Ce qu'on retient

1. **La mémoire ne départage pas les candidats.** Un joueur = une connexion. Une salle fait 8 joueurs, le produit vise quelques dizaines de joueurs en même temps. À 100 connexions, le meilleur candidat (Swoole) en consomme 0,5 Mo, le plus gourmand (AMPHP) 8 Mo. **Ce qui pèse, c'est le noyau Symfony du processus : environ 43 Mo.**
2. **Estimation pour l'ADR 0009** : le processus `realtime` tient en **≈ 60 Mo au repos** et **≈ 62 Mo à 20 joueurs, ≈ 68 Mo à 100, ≈ 100 Mo à 500** (méthode plus bas). Conteneur plafonné à **160 Mo**, avec sortie propre du processus au-delà de **128 Mo** (ADR 0003 point 7).
3. **Le choix se fait sur le reste** : maintenance, compatibilité PHP 8.5, ce qu'il faut écrire soi-même pour l'ADR 0005 (Origin, plafonds, battement de cœur, arrêt propre), cohabitation avec Doctrine, tests.

## Les candidats (vérifiés à la source le 2026-12-20)

| Candidat | Version | Publiée | PHP | Maintenance | Remarque |
|---|---|---|---|---|---|
| `workerman/workerman` | 5.2.4 | 2026-11-13 | ≥ 8.1 | active (dépôt modifié le 2026-12-06, 11,5 k étoiles) | pur PHP, boucle d'événements maison, un processus maître + un worker |
| `amphp/websocket-server` | 4.0.0 | 2023-12-29 | ≥ 8.1 | **dépôt actif** (2026-12-15), mais peu de versions : la bibliothèque est stable ; `amphp/http-server` 3.4.10 (2026-11-22), `amphp/websocket` 2.0.5 (2026-11-01) | pur PHP, fibres (Revolt), typé de bout en bout |
| `cboden/ratchet` (+ ReactPHP) | 0.4.4 | **2021-12-14** | ≥ 5.4 | dépôt peu actif (dernier commit 2026-06) | **avertissements `Deprecated` sous PHP 8.5** (voir plus bas) |
| Swoole (extension) | 6.3.2 | 2026-12-18 | 8.x | très active | extension C à compiler dans l'image |
| OpenSwoole (extension) | 26.11.1 | 2026-11-20 | ≥ 8.3 | active | fork de Swoole ; échoue sans `libbrotli-dev` (ajouté au Dockerfile du spike) |

Écartés sans prototype : Laravel Reverb (dépend du framework Laravel), Hyperf (framework entier), `textalk/websocket` (client). Un service dans un autre langage ou un service tiers sont déjà écartés par l'ADR 0003.

## Méthode

- **Même base que la production** : image `dunglas/frankenphp:1.14.2-php8.5.14-bookworm` (ADR 0010), **PHP 8.5.14 ZTS** (thread-safe, ce que fournit FrankenPHP). Swoole et OpenSwoole se compilent et tournent sur ce PHP.
- Un serveur « salle d'écho » par candidat : tout message reçu est renvoyé à **toutes** les connexions ; le message `stats` rend le nombre de connexions que le serveur voit.
- Un client de charge en PHP (poignée de main faite à la main, trames masquées) ouvre 50, puis 200, puis 500 connexions **inactives**, et mesure à chaque palier :
  - la mémoire **PSS** de l'arbre de processus du serveur (mémoire proportionnelle : les pages partagées ne comptent qu'une fois, plus juste que la RSS) ;
  - le temps de diffusion jusqu'au **dernier** destinataire (20 essais ; il inclut le temps de lecture du client, donc compare les candidats entre eux plus qu'il ne donne une valeur absolue).
- Puis une **coupure brutale** de 10 % des clients (paquet `RST`, sans trame de fermeture) et un **`SIGTERM`** au serveur avec les connexions ouvertes.

## Mesures (500 connexions inactives)

| | Repos (Mo) | 50 | 200 | 500 | Ko par connexion | Diffusion à 500 (p50 / p95) | Coupure brutale | `SIGTERM` avec 450 connexions |
|---|---|---|---|---|---|---|---|---|
| Swoole 6.3.2 | 20,1 | 20,3 | 21,1 | 22,5 | **≈ 5** | 2,8 / 3,1 ms | vue (450/450) | arrêt en 0,01 s, aucune trame de fermeture |
| OpenSwoole 26.11.1 | 18,2 | 18,9 | 19,7 | 21,2 | ≈ 6 | 3,2 / 4,3 ms | vue | 0,01 s, aucune trame |
| Workerman 5.2.4 | **14,3** | 15,1 | 15,9 | 19,4 | ≈ 10 | 3,2 / 3,5 ms | vue | 1,0 s, aucune trame de fermeture (la connexion tombe) |
| Ratchet 0.4.4 | 15,3 | 17,2 | 20,3 | 26,4 | ≈ 23 | 3,7 / 4,8 ms | vue | 0,01 s : processus tué, rien de propre sans code en plus |
| AMPHP 4.0.0 | 16,7 | 22,0 | 33,8 | 56,9 | ≈ 82 | 9,4 / 13,9 ms | vue | **3,1 s, trame de fermeture envoyée aux 450 clients** |

Toutes les bibliothèques ont ouvert les 500 connexions sans échec et ont **vu** la disparition des 50 clients coupés brutalement (450 connexions restantes côté serveur). Aucune n'a fui de mémoire pendant ces essais courts.

## Le processus complet : noyau Symfony et base

Le vrai processus temps réel porte le noyau Symfony de production, ses bus et sa connexion PostgreSQL ([`spike/noyau.php`](spike/noyau.php), exécuté dans le conteneur `php` du projet, `APP_ENV=prod`, 3 000 requêtes `GET /api/v1/moi` : sécurité, bus de requêtes, SQL, sans le serveur HTTP) :

| Étape | Mémoire (PSS) |
|---|---|
| PHP + autoload + dotenv | 27,7 Mo (le binaire FrankenPHP est gros ; ces pages sont partagées) |
| noyau démarré | 28,9 Mo |
| après la première requête (connexion à la base ouverte, conteneur chauffé) | **43,1 Mo** |
| après 3 000 requêtes | **43,2 Mo** (+ 14 Ko côté PHP) : **aucune fuite**, 3,0 ms par requête |

**Estimation** : noyau 43 Mo + bibliothèque et serveur (au plus 17 Mo, valeur « repos » d'AMPHP, qui compte une partie du noyau deux fois) = **≈ 60 Mo** ; puis 82 Ko par connexion : 20 joueurs ≈ 62 Mo, 100 joueurs ≈ 68 Mo, 500 ≈ 100 Mo. À titre indicatif, `docker stats` sur le développement donne ≈ 117 Mo pour l'API et ≈ 98 Mo pour PostgreSQL au repos : **le projet entier pèse de l'ordre de 280 Mo** (API + base + temps réel), plus le front statique (négligeable). C'est la valeur à mettre dans la règle des 70 % de l'ADR 0009 (choix A ou B).

## Cohabitation avec Doctrine (les points de l'ADR 0003, point 6)

- **Connexion de base qui meurt** ([`spike/coupure_base.php`](spike/coupure_base.php)) : `pg_terminate_backend` sur la connexion du processus. La requête suivante échoue avec `Doctrine\DBAL\Exception\ConnectionLost` ; **la requête d'après réussit** : la connexion se rouvre toute seule. Conséquence pour JB-007 : l'adaptateur attrape `ConnectionLost` et **rejoue la commande une fois** (la coupure arrive à la première requête SQL, avant tout effet) ; sinon il répond par une erreur temporaire que le client peut réessayer.
- **Pas d'ORM** : le projet utilise DBAL (repositories SQL) ; il n'y a pas d'`EntityManager` à vider. Les services « remettables à zéro » de Symfony sont réinitialisés par le noyau avant le message suivant, comme entre deux requêtes (3 000 requêtes, mémoire stable).
- **Coroutines** ([`spike/coroutines/`](spike/coroutines/)) : deux messages arrivent ensemble, chacun fait un appel bloquant de 0,5 s. Avec Swoole par défaut : **1,00 s** (l'un après l'autre, sûr). Dès que `hook_flags => SWOOLE_HOOK_ALL` est réglé (réglage courant dans les exemples, et qui vise à rendre le SQL « asynchrone », y compris `pdo_pgsql`) : **0,50 s**, les gestionnaires **s'entrelacent** sur la même connexion de base et le même bus transactionnel : exactement ce que l'ADR 0003 veut éviter. Swoole demande donc de ne **jamais** activer les hooks. Les serveurs en pur PHP (Workerman, Ratchet, AMPHP) n'entrelacent rien tant qu'un appel est bloquant : un appel SQL bloque la boucle le temps de la requête (≈ 3 ms), ce qui convient à notre charge.

## Ce que chaque bibliothèque donne pour l'ADR 0005

| Besoin (ADR 0005) | AMPHP | Workerman | Swoole / OpenSwoole | Ratchet |
|---|---|---|---|---|
| Vérifier `Origin` à la poignée de main | `AllowOriginAcceptor` fourni | à écrire (`onWebSocketConnect`) | à écrire | `OriginCheck` fourni |
| Taille maximale d'un message | `Rfc6455ParserFactory` (`messageSizeLimit`, `frameSizeLimit`) | `maxPackageSize` de la connexion | `package_max_length` | par défaut le quart de `memory_limit` (trop large) |
| Débit par connexion (seau à jetons) | `ConstantRateLimit` fourni, actif par défaut | à écrire | à écrire | à écrire |
| Battement de cœur (client mort sans fermeture) | `PeriodicHeartbeatQueue` fourni, actif par défaut | minuteur + trame `ping` à écrire | `heartbeat_check_interval` fourni | `enableKeepAlive` fourni |
| Arrêt propre annoncé aux clients | **fourni** (trame de fermeture à tous, mesuré) | à écrire | à écrire | à écrire |
| Compatible PHP 8.5 sans avertissement | oui | oui | oui | **non** (`Deprecated` dès le démarrage : `IoServer::__construct`, `WsServer::onOpen`…) |
| Intégration à une commande Symfony | une classe `WebsocketClientHandler`, aucun état global | état global (`Worker::runAll()` lit `$argv`, fichiers pid et journal) | serveur objet, mode « base » | boucle ReactPHP |
| Dans l'image existante | `composer require` | `composer require` | **compiler une extension C** dans l'image partagée avec l'API | `composer require` |

## Décision

**`amphp/websocket-server` 4.0**, pour ces raisons :

- il fournit **déjà** ce que l'ADR 0005 demande (Origin, plafond de débit, battement de cœur, taille des messages, arrêt avec trame de fermeture) : moins de code de sécurité à écrire et à tester soi-même ;
- pur PHP, **aucune extension à compiler** dans l'image que partage l'API (ADR 0010), compatible PHP 8.5 ZTS sans avertissement ;
- un gestionnaire de client est **une classe qui reçoit un objet `WebsocketClient`** : l'adaptateur `Infrastructure/Realtime/` se teste avec un faux client, sans état global ;
- le surcoût de mémoire (82 Ko par connexion) est sans effet à notre échelle ;
- un client WebSocket du même écosystème (`amphp/websocket-client`) permet les quelques tests de bout en bout prévus par l'ADR 0003.

**Risques et parades**

- Peu de publications de `amphp/websocket-server` (la dernière date de 2023) et peu d'utilisateurs (≈ 37 000 installations par mois contre ≈ 210 000 pour Workerman) : les dépendances, elles, sont à jour. Si la bibliothèque devait être abandonnée, le **repli est Workerman 5** (actif, 10 Ko par connexion, mêmes mesures), derrière le même port d'adaptateur : l'adaptateur `Realtime/` ne contient aucune règle de jeu et reste mince.
- Boucle à un seul fil : un appel bloquant (SQL ≈ 3 ms) retient tout le monde ; le gros calcul et les appels externes restent **interdits** dans le gestionnaire (ADR 0003 point 7). Sans l'extension `ev` ou `uv`, Revolt utilise `stream_select` : sans conséquence jusqu'à quelques centaines de connexions ; à revoir seulement au-delà de 1 000.
- Délai d'arrêt : 3 s mesurés avec 450 connexions ; `stop_grace_period` du conteneur ≥ 10 s.

## Reproduire

Depuis `docs/realtime/spike/` (les chemins sont relatifs à ce dossier ; aucun PHP sur l'hôte, tout tourne dans Docker) :

```
docker build -t spike-base      -f Dockerfile.base .
docker build -t spike-swoole    -f Dockerfile.swoole .
docker build -t spike-openswoole -f Dockerfile.openswoole .
./installer.sh                         # installe Workerman, Ratchet et AMPHP dans leurs dossiers
./run.sh spike-base workerman          # puis : ratchet, amphp
./run.sh spike-swoole swoole
./run.sh spike-openswoole openswoole
```

Le noyau Symfony et la coupure de base se mesurent dans le conteneur du projet (`make start` d'abord) :

```
docker compose exec -T -e APP_ENV=prod -e APP_DEBUG=0 php php bin/console cache:warmup
docker compose cp noyau.php php:/tmp/noyau.php && docker compose exec -T -e APP_ENV=prod -e APP_DEBUG=0 php php /tmp/noyau.php
docker compose cp coupure_base.php php:/tmp/coupure_base.php && docker compose exec -T -e APP_ENV=prod -e APP_DEBUG=0 php php /tmp/coupure_base.php
```

L'essai des coroutines : `docker run --rm -v "$PWD:/spike" -e COROUTINES=1 -e HOOK=1 spike-swoole sh -c 'cd /spike/coroutines; php server.php >/tmp/s.log 2>&1 & sleep 2; php client.php'` (sans `HOOK=1`, ou avec `COROUTINES=0` : 1,00 s).
