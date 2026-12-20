# Héberger Soirée jeux à côté d'un autre projet

Source de vérité : ADR 0009. Ce fichier est le **mode d'emploi** pour décider et pour agir, une étape à la fois avec le propriétaire.

## 1. Ce qu'on sait (à re-mesurer)

- Un droplet DigitalOcean héberge déjà un autre projet : Docker Compose, une bordure Caddy qui occupe les ports 80 et 443, un back, un front, une base PostgreSQL. Selon les notes de ce projet, le serveur a **1 Go de RAM** et rien ne s'y construit.
- Ce projet-ci ajoute : une API, un **processus WebSocket long**, un front statique, sa **propre base**. C'est plus lourd qu'une API classique.

## 2. Mesurer (lecture seule, c'est lui qui lance et colle le résultat)

Une commande à la fois, avec le but :

1. « Combien de mémoire a le serveur, et combien est déjà prise ? » → `free -m`
2. « Quel conteneur prend quoi ? » → `docker stats --no-stream`
3. « Reste-t-il de la place sur le disque ? » → `df -h /`
4. « Le serveur a-t-il déjà manqué de mémoire ? » → `dmesg -T | grep -i -E "out of memory|oom" | tail`
5. « Y a-t-il un espace d'échange (swap) ? » → `swapon --show`

Comparer à l'estimation de mémoire du spike JB-002 (`docs/realtime/spike-resultats.md` : projet entier ≈ 280 Mo, dont temps réel ≈ 62 Mo pour 20 joueurs et ≈ 68 Mo pour 100). Règle de départ de l'ADR : si l'existant + ce projet dépassent environ **70 %** de la RAM, choisir B ou redimensionner.

## 3. Choix A — même droplet

À faire **par le propriétaire avec l'agent de l'autre projet** (jamais par un agent de celui-ci) :
- un bloc de site `soiree-jeux.kantin.eu` dans la bordure existante (routes : `/api/*` → `php`, `/ws` → `realtime`, reste → `front`, mêmes limites de corps et en-têtes que l'ADR 0009) ;
- un réseau Docker externe partagé, joint par la bordure et par les services de ce projet ;
- l'enregistrement DNS `A` de `soiree-jeux` vers l'adresse du droplet.
Ce projet fournit `deploy/edge-fragment.md` (le texte exact à appliquer) et vérifie après coup qu'une requête `https://soiree-jeux.kantin.eu/api/v1/health` répond.
Risques à dire franchement : la mémoire, et une panne de la bordure coupe les deux projets.

## 4. Choix B — droplet dédié

- Créer le droplet (c'est lui qui le fait dans la console DigitalOcean, tu le guides) ; le configurer par un script de préparation lu avant (utilisateur de déploiement, pare-feu 22/80/443, mises à jour automatiques de sécurité, Docker).
- Le compose de `deploy/` inclut `edge`. DNS : `A` de `soiree-jeux` vers la nouvelle adresse (le nom reste sous `kantin.eu`).
- Coût mensuel : à valider par lui avant de créer.

## 5. Dans les deux cas

Dossier dédié sur le serveur, utilisateur et clé de déploiement dédiés et restreints, base dans un conteneur à part, sauvegardes à part, environnement GitHub `production` à part. Le projet doit pouvoir passer de A à B en changeant uniquement `deploy/`.
