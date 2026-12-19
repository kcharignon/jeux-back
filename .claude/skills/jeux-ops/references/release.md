# Publier une version

Une version = un tag `vX.Y.Z` sur `main`, par dépôt. Back et front se publient séparément.

1. Vérifier que `main` est vert (CI) et que la feuille de route est à jour.
2. Le contrat a-t-il changé ? Si oui, **le back d'abord** (compatible avec l'ancien front), puis le front fige le nouveau contrat.
3. Créer la release : `gh release create vX.Y.Z --target main --generate-notes` (le workflow refuse un tag qui n'est pas une version, un commit absent de `main`, ou une CI rouge).
4. Suivre le run (`gh run watch`). Quand il attend l'approbation du déploiement, **prévenir le propriétaire** (il clique « Review deployments ») ; ne jamais approuver à sa place.
5. Après approbation : sauvegarde de la base, `pull`, démarrage, contrôle de santé, retour automatique si le contrôle échoue. Vérifier : `GET /api/v1/health`, une connexion WebSocket de bout en bout, un tour de jeu à deux.
6. Dire au propriétaire ce qui a changé pour lui en deux phrases.

Un déploiement redémarre le temps réel : choisir un moment sans soirée (voir avec lui).
