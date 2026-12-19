---
name: jeux-ops
description: Mettre en production, publier une release, revenir en arrière, sauvegarder, restaurer ou diagnostiquer le serveur de Soirée jeux (DigitalOcean, Docker Compose, GHCR, bordure Caddy, processus WebSocket), et cohabiter avec un autre projet hébergé chez le même hébergeur. À utiliser pour « déployer », « release », « rollback », « sauvegarde », « le site est tombé », « les parties se coupent », la première mise en production, le choix entre le droplet existant et un droplet dédié, ou toute modification de `deploy/` et des workflows de release.
---

# jeux-ops — exploiter la production de Soirée jeux

## 0. Avant toute chose

1. Lire `docs/adr/0009-deploiement-et-hebergement-partage.md` : source de vérité. En cas de désaccord avec ce skill, l'ADR gagne.
2. Le propriétaire **n'est pas devops** (et le français est sa langue) : **une seule étape par message**, le but en une phrase, ce qu'il doit voir si ça marche, puis tu attends son résultat. Jamais de liste d'étapes à la suite. Chaque terme nouveau est défini (« bordure » = le service qui reçoit les visites d'Internet et les envoie au bon endroit).
3. **Aucun secret** dans le chat, dans un fichier du dépôt ni dans une image. Il saisit lui-même les valeurs ; tu fournis les commandes qui les génèrent *sur le serveur*.
4. **Tu ne te connectes pas à un serveur de production de ta propre initiative.** Tu prépares un script (dans un dossier temporaire de la session, jamais dans le dépôt s'il contient une adresse ou un nom d'utilisateur) et tu lui demandes de le lancer (`! commande` dans la session). Lecture seule d'abord, toujours. Si le propriétaire t'a donné un accès en lecture, tu l'utilises pour lire, jamais pour écrire.
5. **Tu ne touches jamais à l'autre projet** hébergé sur le même serveur : ni ses fichiers, ni sa configuration, ni son code. Si une modification de sa bordure est nécessaire (choix A de l'ADR 0009), tu rédiges le fragment à appliquer et c'est le propriétaire qui l'applique avec l'agent de l'autre projet.

## 1. Quelle recette ?

| Demande | Fichier |
|---|---|
| Choisir où héberger (droplet existant ou dédié), mesurer la mémoire, comprendre ce qui est partagé | `references/hebergement-partage.md` |
| Publier une version du back ou du front | `references/release.md` |
| Ça ne marche plus : retour arrière, restauration, parties coupées, diagnostic | `references/incident.md` |

## 2. Règles

- Une release = un tag `vX.Y.Z` sur un commit de `main` ; jamais de `latest` ; le workflow refuse le reste. Le serveur ne construit **jamais** une image : il ne fait que `pull`.
- Toute migration reste **compatible avec la version précédente du code** (« élargir puis contracter ») : le retour arrière remet le code, pas le schéma. Une colonne retirée se retire une release **après** que le code ne la lit plus.
- Le front N et le back N−1 (et l'inverse) coexistent le temps d'un déploiement ; le protocole WebSocket suit sa règle d'évolution (ADR 0005). Le back se déploie d'abord quand le contrat change de façon compatible.
- Un déploiement redémarre le processus temps réel : il annonce l'arrêt (`server.shutdown`), ferme proprement, les clients se reconnectent et reprennent. Préférer un moment sans soirée en cours ; vérifier avec le propriétaire.
- **L'approbation du déploiement est au propriétaire** (environnement GitHub `production`, « Review deployments ») : tu crées la release, tu suis le run, tu le préviens dès qu'il attend son approbation, **tu ne l'approuves jamais**.
- Avant de toucher à `deploy/`, au `Dockerfile` ou à l'entrypoint : `make deploy-smoke` (la CI le rejoue).
- Aucun port publié par un service autre que la bordure ; aucun accès à la base depuis Internet ; en-têtes de sécurité posés par la bordure ; HSTS sans `includeSubDomains` tant que le domaine parent héberge d'autres choses.
- Sauvegardes : avant chaque déploiement et chaque nuit, vérifiées par une relecture, 14 conservées, **une copie hors du serveur**, restauration essayée au moins une fois. Une sauvegarde jamais restaurée n'existe pas.
- Journaux : taille bornée (rotation), jamais le corps d'un message de jeu, un secret ou un ticket.
- Changer une règle d'exploitation = mettre à jour l'ADR 0009, `CLAUDE.md`, ce skill et `docs/production.md` dans le même commit.

## 3. Le serveur en bref (à compléter par JB-010)

Rien n'est encore déployé. À renseigner dans `docs/production.md` dès la première mise en production : nom et taille du droplet, dossier du projet, utilisateur de déploiement et restriction de sa clé, services et leur rôle, où sont les sauvegardes, comment lire l'état en lecture seule, comment revenir en arrière.

## 4. Pièges

- **Un second Caddy sur la même machine ne démarre pas** : les ports 80 et 443 sont pris par la bordure existante.
- **Le groupe `docker` équivaut à root** : une clé de déploiement qui l'obtient peut lire les conteneurs et les données de l'autre projet. Restreindre la clé (utilisateur dédié, commande imposée limitée au script de déploiement de ce projet).
- Dans un script lancé par `ssh … 'bash -s' < script`, toute commande `docker compose exec` doit recevoir `< /dev/null` (ou son propre fichier en entrée) : sinon elle avale le reste du script.
- Un serveur de 1 Go de mémoire qui reçoit un processus long en plus d'une base et d'une API peut être tué par le noyau (« OOM ») : mesurer avant de choisir (`free -m`, `docker stats --no-stream`), garder de la marge, limiter la mémoire de chaque conteneur dans le compose.
- Oublier de redémarrer `realtime` en même temps que `php` : deux versions du code qui parlent à la même base avec des règles différentes.
- Un certificat HTTPS qui ne se délivre pas : le DNS du sous-domaine ne pointe pas (encore) vers la bonne machine.
