# JB-010 — Déploiement : image, release, `deploy.sh`, `deploy-smoke`, sauvegardes, bordure

**Type** : exploitation, **avec le propriétaire** (une étape par message, il n'est pas devops). **Effort conseillé** : élevé (sécurité de l'infrastructure). Skill `/jeux-ops`.

## Contexte

ADR 0009. Le choix A (droplet existant, bordure partagée) ou B (droplet dédié) doit être tranché avant ce ticket (Q7).

## À faire

1. `Dockerfile` de production (une image, deux commandes : API et temps réel), `deploy/compose.yaml`, `deploy/deploy.sh`, `deploy/backup.sh`, `deploy/.env.example`, `deploy/smoke-test.sh`, `make deploy-smoke` rejoué par la CI.
2. Workflow de release : tag `vX.Y.Z` sur `main`, tests, image publiée sur GHCR, déploiement par SSH avec **approbation du propriétaire** (environnement GitHub `production`). Clé de déploiement restreinte à ce projet (ADR 0009 décision 7).
3. Si **A** : écrire `deploy/edge-fragment.md`, le fragment de configuration que le propriétaire appliquera lui-même à la bordure de son autre projet (bloc de site, réseau externe) ; ne **jamais** toucher à l'autre projet.
   Si **B** : service `edge` dans le compose, DNS `soiree-jeux` vers le nouveau droplet.
4. Sauvegarde vérifiée, **restauration essayée** une fois, copie hors serveur (Q11).
5. Arrêt propre du processus temps réel (message `server.shutdown`, `stop_grace_period`), reprise des clients.
6. `docs/production.md` : ce qui tourne, où, comment lire l'état, comment revenir en arrière.

## Critères d'acceptation

- Une release de test se déploie, passe le contrôle de santé, et un retour arrière automatique est **essayé** (version volontairement cassée).
- Un client WebSocket se reconnecte tout seul après un redéploiement.
- Aucun secret dans git, dans l'image ni dans le chat.
