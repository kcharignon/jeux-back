# Environnement de développement : Docker sous WSL, ports, droits

Décision : ADR 0010. Ce fichier est le **dépannage**. Tout est vérifié sur la machine du propriétaire (Windows + WSL 2 + Docker Desktop) ; re-vérifie avant de t'y fier.

## Ce qui n'existe PAS sur l'hôte

- Pas de `php`, de `composer`, de `python3`. Ne cherche pas à les installer : `docker compose exec php <commande>` (ou `make sh`). Pour un script d'édition, utilise `sed`, un outil d'édition de fichiers, ou un script dans le conteneur, pas Python.
- `vendor/` côté hôte peut être absent ou périmé : **lis le code des dépendances dans le conteneur**.
- Node existe côté hôte (nvm) mais n'a rien à faire ici (c'est le front, qui tourne aussi dans Docker).

## Docker ne répond pas

- Message « The command 'docker' could not be found in this WSL 2 distro » : Docker Desktop (Windows) est arrêté, ou l'intégration WSL est coupée (Settings → Resources → WSL integration). **C'est au propriétaire de le démarrer** ; dis-le-lui, ne contourne pas.
- Après un plantage de WSL : relancer Docker Desktop, puis `make start`.

## Ports

- Les ports courants (80, 443, 8080, 8443) sont probablement pris par d'autres projets de la machine. Utiliser les ports hauts du projet (ADR 0010 point 6), **les lire dans `compose.yaml`/`README.md`**, et vérifier avant de lancer : `docker ps --format '{{.Names}} {{.Ports}}'`.
- **Ne jamais arrêter ni redémarrer un conteneur qui n'est pas de ce projet**, même s'il gêne : demande au propriétaire.
- Un `docker compose up` nu qui échoue sur « port is already allocated » = un port de plus à déplacer dans `compose.override.yaml`, pas un conteneur à tuer.

## Fichiers qui appartiennent à root

Ce que le conteneur écrit (recettes de packages, clés JWT, baselines générées, migrations générées) peut appartenir à `root` si l'image ne tourne pas avec l'UID de l'hôte. Avant d'éditer depuis l'hôte :
`docker compose exec php chown 1000:1000 <fichier>`
Corriger la cause (ADR 0010 point 7) plutôt que de répéter le `chown`.

## Processus longs et mode « worker »

- Si l'API tourne en mode worker (FrankenPHP, Swoole…), **les services du conteneur survivent entre les requêtes** : un cache dans une propriété statique ou un service « avec mémoire » fuit d'une requête à l'autre. Pas d'état statique ; teste deux requêtes de suite.
- Le serveur temps réel est **toujours** un processus long (ADR 0003) : après un changement de code, **redémarre-le** (`docker compose restart realtime`), il ne se recharge pas tout seul.
- La connexion à la base d'un processus long meurt si PostgreSQL redémarre : le message suivant échoue avec `Doctrine\DBAL\Exception\ConnectionLost`, le d'après réussit (la connexion se rouvre seule). L'adaptateur temps réel attrape `ConnectionLost` et rejoue la commande une fois (essai dans `docs/realtime/spike/coupure_base.php`, résultats dans `docs/realtime/spike-resultats.md`).

## Git et montages

- **Jamais `git stash -u`** (ni `git clean -fdx`) si le compose monte un dossier vide non suivi (export, `var/`, volumes de développement) : il le supprime et le conteneur ne redémarre plus (« error mounting … »). Pour comparer avant/après : `git stash push` (fichiers suivis seulement). Si un montage est cassé : recréer le dossier (`mkdir -p …`) puis `make start`.
- Garder le dépôt **dans le système de fichiers de WSL** (`/home/...`), pas sous `/mnt/c/...` : sinon tests et `composer install` sont très lents.

## Outils de qualité

- **Deptrac** : `--config-file=…` doit **précéder** les autres options, sinon « Could not load deptrac.yaml ».
- PHPStan et PHPUnit ont besoin de mémoire : si un conteneur est tué sans message, regarder `docker stats` et `dmesg` avant d'accuser le code.
- La suite de tests complète tourne **en série** par `make test` (référence) et **en parallèle** par `make test-fast` (une base par processus ; un test qui échoue seulement en parallèle a un état partagé hors base : le corriger, ne pas le masquer).

## Avant de dire « ça marche »

`make install && make start && make test && make quality` sur un clone neuf, avec les ports habituels occupés. Si une étape demande une action manuelle, c'est un défaut du squelette (JB-003) à corriger, pas à documenter autrement.
