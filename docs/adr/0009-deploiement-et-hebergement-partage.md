# 0009 — Déploiement par release, bordure partagée, hébergement avec un autre projet

- **Statut** : Proposed (le choix A ou B ci-dessous est au propriétaire, ticket JB-010 ; question Q7 de `docs/questions-ouvertes.md`)
- **Date** : 2026-12-19
- **Liens** : [0001](0001-deux-depots-un-sous-domaine.md), [0003](0003-temps-reel-serveur-autoritaire.md), skill `/jeux-ops`, `jeux-front/docs/adr/0006-deploiement-par-release.md`

## Contexte

Faits relevés auprès du propriétaire, à **re-mesurer** avant de décider (`free -m`, `docker stats`, `df -h` sur le serveur) :

- Un droplet DigitalOcean héberge déjà **l'autre projet** du propriétaire : Docker Compose, une **bordure** (Caddy) qui est le seul service ouvert sur Internet (ports 80 et 443, un site par nom de domaine, HTTPS automatique), un back, un front statique et une base PostgreSQL. D'après les notes de ce projet, **le serveur a 1 Go de RAM** : rien ne se construit dessus, les images viennent d'un registre.
- La bordure occupe déjà les ports 80 et 443 : **un second Caddy ne peut pas démarrer** à côté sur la même machine.
- Une release GitHub construit l'image, la publie sur GHCR, puis déploie par SSH avec sauvegarde, contrôle de santé et retour arrière automatique du code. L'environnement GitHub `production` demande l'approbation du propriétaire.
- Ce projet ajoute un processus long (WebSocket) et sa propre base : la charge mémoire est supérieure à celle d'une API classique.

## Décision

1. **Le déploiement est indépendant** de celui de l'autre projet : dossier, fichier d'environnement, base de données (son propre conteneur PostgreSQL), sauvegardes, clé de déploiement, environnement GitHub. **Aucun accès** à ce que l'autre projet possède.
2. **Une release GitHub déploie** (tag `vX.Y.Z` sur `main`, jamais `latest`) : la CI de chaque dépôt teste, construit l'image, la publie sur GHCR (`ghcr.io/<propriétaire>/jeux-back`, `…/jeux-front`) puis lance `deploy.sh back|front vX.Y.Z` : sauvegarde de la base lisible et vérifiée, `pull`, `up -d --wait`, contrôle de santé réel, **retour automatique** à la version précédente si le contrôle échoue. Le serveur ne construit jamais rien.
3. **L'infrastructure vit dans `deploy/` du dépôt back** (compose, scripts, modèle d'environnement) et est testée comme du code (`make deploy-smoke`, rejoué en CI). La release du front n'appelle que `deploy.sh front <version>`.
4. **Services** : `php` (API HTTP, sans état), `realtime` (même image, commande WebSocket, `restart: unless-stopped`, `stop_grace_period` suffisant pour un arrêt propre), `database` (PostgreSQL), `front` (SPA statique) et, si le choix B est retenu, `edge` (bordure). **Aucun port n'est publié** par ces services sauf `edge`.
5. **Routage à la bordure** pour `soiree-jeux.kantin.eu` : `/api/*` vers `php`, `/ws` vers `realtime` (Caddy relaie les mises à niveau WebSocket sans réglage), le reste vers `front`. Limite des corps de requête à 1 Mo sur l'API ; les délais de lecture du corps sont bornés ; en-têtes communs posés par la bordure (HSTS d'un an **sans** `includeSubDomains`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`).
6. **Deux façons d'héberger, à choisir avec le propriétaire** :
   - **A — même droplet, bordure partagée.** La bordure de l'autre projet reçoit **un bloc de site de plus** pour `soiree-jeux.kantin.eu` et un **réseau Docker externe partagé** pour atteindre `php`, `realtime` et `front`. Cette modification touche l'autre projet : **elle est faite par le propriétaire avec l'agent de l'autre projet, jamais par un agent de celui-ci** ; ce projet fournit seulement le fragment de configuration (`deploy/edge-fragment.md`, à écrire par JB-010). Coût : aucun serveur de plus ; risque : la mémoire (1 Go) et un couplage de pannes (la bordure tombe pour les deux).
   - **B — droplet dédié.** Un second droplet avec sa propre bordure, le DNS `soiree-jeux` pointe vers sa nouvelle adresse (un enregistrement `A`, toujours sous `kantin.eu`). Coût mensuel supplémentaire à valider par le propriétaire ; indépendance totale (pannes, mémoire, sauvegardes, déploiements).
   - **Recommandation de départ** : décider avec les mesures du spike JB-002 ([`docs/realtime/spike-resultats.md`](../realtime/spike-resultats.md)) : le projet entier pèse **de l'ordre de 280 Mo** (API ≈ 120 Mo, PostgreSQL ≈ 100 Mo, temps réel ≈ 60 Mo au repos et ≈ 68 Mo à 100 joueurs ; chiffres de développement, indicatifs) ; il reste à connaître la mémoire déjà utilisée sur le droplet. Si la mémoire déjà utilisée par l'autre projet plus la charge estimée de celui-ci dépasse environ 70 % de la RAM, choisir B (ou redimensionner le droplet existant, ce qui revient à une décision de coût). Le projet est écrit pour fonctionner dans les deux cas **sans changer le code** : seuls `deploy/` et la bordure diffèrent.
7. **Secrets** : jamais dans git, dans une image, ni dans le chat. Ceux de la CI sont des secrets de l'environnement GitHub `production` (approbation du propriétaire) ; ceux de l'application sont dans un fichier d'environnement du serveur (droits 600). Sur le serveur, la clé de déploiement de ce projet est **restreinte** (utilisateur dédié et commande imposée, limitée à `deploy.sh` de ce projet) : appartenir au groupe `docker` équivaut à être root et donnerait accès aux conteneurs de l'autre projet.
8. **Migrations** compatibles avec la version précédente du code (« élargir puis contracter ») : le retour arrière remet le code, pas le schéma. Elles s'appliquent au démarrage, en une transaction.
9. **Compatibilité d'une version à l'autre** : le front N et le back N−1 (et l'inverse) doivent coexister le temps d'un déploiement ; le protocole temps réel suit la règle d'évolution de l'ADR 0005.
10. **Déploiement et parties en cours** : un déploiement redémarre `realtime`. Il envoie à chaque client un message d'arrêt annoncé, ferme proprement, et les clients se reconnectent et reprennent (ADR 0005). Aucune partie n'est perdue (ADR 0004). Un déploiement se fait de préférence hors des soirées.
11. **Sauvegardes** : `pg_dump` vérifié avant chaque déploiement et chaque nuit, les 14 dernières conservées, **au moins une copie hors du serveur** (emplacement à décider avec le propriétaire) ; la restauration est essayée au moins une fois avant la mise en production.
12. **Observabilité minimale** : `GET /api/v1/health`, journaux JSON sans corps de message ni secret, nombre de connexions et mémoire du processus temps réel lisibles par une commande console en lecture seule.

## Conséquences

- Positives : indépendance des déploiements ; aucune intervention dans l'autre projet sans le propriétaire ; passage de A à B sans réécriture.
- Négatives : le choix A couple la disponibilité des deux projets et la mémoire ; le choix B coûte un serveur de plus.
- Garde-fou : `make deploy-smoke` en CI ; le jeu de variables d'environnement est listé dans le compose avec ses valeurs par défaut ; ni port publié ni secret dans les fichiers versionnés.

## Alternatives écartées

- Un second Caddy sur la même machine → les ports 80 et 443 sont pris.
- Publier `realtime` sur un port public → contourne la bordure, le HTTPS et les en-têtes ; le WebSocket passe par `/ws` sur le port 443.
- Construire les images sur le serveur → 1 Go de RAM, et on ne déploie que ce que la CI a testé.
