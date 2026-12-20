# JB-013 — Changer de pseudo, même après avoir rejoint une salle

**Type** : fonctionnalité. **Dépend de** : JB-005 (`Identite`), JB-006 (`Salle`). **Décision** : demande du propriétaire du 2026-12-20, qui amende l'ADR 0007 point 3 (« le pseudo de joueur ne se change pas »).

## Parcours (geste de joueur)

Un proche s'est trompé de pseudo, ou veut un autre nom pour la soirée. Il touche son nom, en tape un nouveau : les autres le voient tout de suite sous ce nom, **à la même place, avec le même rang** (l'hôte reste hôte). Si quelqu'un porte déjà ce nom dans la salle, il le voit et en choisit un autre : rien n'a changé, il ne perd rien.

## Décision

- Route `PUT /api/v1/moi/pseudo`, corps `{pseudo}` (schéma `ChangerPseudoCorps`), réponse `200` = le joueur à jour, **même forme que `GET /moi`** (salle comprise) : le front épargne un appel (ADR 0006).
- Le changement est **un seul geste, tout ou rien** : le pseudo du joueur (`Identite`) ET celui qu'il porte dans sa salle courante (`Salle`) changent dans la même transaction du bus de commandes. `Identite` ne connaît pas `Salle` : le port `PseudoDansSalle` (`Application/Port/`) est adapté par `PseudoDansSalleAcl`, qui envoie `ChangerPseudoMembreCommand`, publiée par `Salle`.
- Règles : mêmes règles de forme que partout (2 à 20 caractères, NFC, sans caractère invisible). Unicité **dans la salle**, casse et accents ignorés (`cle()`), **hors soi-même** : `lea` pour `Lea` est permis (changer la casse de son propre pseudo). Un pseudo libéré (`Bruno` devenu `Brutus`) peut être repris tout de suite.
- Erreurs : `422 PSEUDO_INVALIDE`, `400 REQUETE_INVALIDE` (pseudo absent ou pas du texte), `409 PSEUDO_DEJA_PRIS`, `401 NON_AUTHENTIFIE`, `429`. Aucun nouveau code.
- Sans salle (ou salle expirée) : seul le pseudo du joueur change ; il servira pour la prochaine salle (`creerSalle`, `rejoindreSalle` sans `pseudo`).
- `rejoindreSalle` d'un joueur déjà membre ne change toujours **rien** (le `pseudo` du corps est ignoré) : c'est `changerPseudo` qui renomme. Le pseudo qu'il porte dans la salle est donc celui qu'il s'est donné.
- Ce que le front doit savoir : dans `Salle.joueurs`, le pseudo **n'est plus une clé durable** (il peut changer entre deux lectures) ; l'ordre d'arrivée, lui, ne change pas. Le contrat le dit.

## Concurrence

`JoueurRepository::trouverActif` verrouille maintenant la ligne du joueur (`FOR UPDATE`, dans la transaction du bus) : sans cela, la prolongation de durée de vie (chaque requête authentifiée) pouvait réécrire l'ancien pseudo par-dessus un renommage. Ordre des verrous : **la salle d'abord, puis le joueur**, comme `rejoindreSalle`.

## Critères d'acceptation

- Un membre renommé garde sa place, son rang et son heure d'arrivée ; les autres le voient à la lecture suivante.
- `PSEUDO_DEJA_PRIS` ne change rien nulle part (identité et salle) ; changer la casse de son propre pseudo est accepté.
- Sans salle : le pseudo du joueur change, `GET /moi` le confirme.
- `make quality` et `make test` verts, `make openapi-check` vert (8 opérations).

## Hors périmètre

Annoncer le changement aux autres en temps réel (le serveur WebSocket n'existe pas encore : JB-007 diffusera l'événement), historique des anciens pseudos, plafond propre au changement de pseudo (les 60 requêtes par minute et par joueur des routes authentifiées s'appliquent).
