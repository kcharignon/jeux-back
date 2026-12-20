# JB-007 — Serveur temps réel v1 : ticket, salle en direct, reprise

**Type** : fonctionnalité, en **trois étapes**, chacune sa branche et sa PR, mergeable seule. **Dépend de** : JB-002 (choix : `amphp/websocket-server`, voir [spike](../realtime/spike-resultats.md)), JB-006, JB-013. **Décisions** : [ADR 0011](../adr/0011-evenements-de-salle-entre-api-et-temps-reel.md) (à valider), ADR 0003, 0005, 0007. Le front en fige une copie du contrat (JF-006).

## Parcours (geste de joueur)

Alice et Bruno sont dans la salle. Bruno change de pseudo : Alice le voit **dans la seconde**, à la même place, sans recharger. Le téléphone d'Alice se verrouille puis se rallume : elle retrouve la salle à jour, sans rien faire. Si Bruno ferme l'application, son pion devient gris chez Alice.

## Étape 1 — Fondations REST : ticket, journal d'événements, identifiant public

1. **Ticket WebSocket** (`Identite`) : `POST /api/v1/realtime/tickets` (authentifié) rend `{ticket, expireDans}` ; ticket opaque (32 octets aléatoires, base64url), **stocké haché (SHA-256)**, usage unique, 30 secondes, lié au joueur (ADR 0007 point 6) ; table `ticket_realtime` ; le consommer = `DELETE … RETURNING` atomique ; purge des expirés. Plafond propre (par joueur).
2. **Journal d'événements** (`Salle`, ADR 0011) : `evenement_salle`, `salle.derniere_seq`, événements de domaine `MembreArrive` / `MembreParti` / `MembreRenomme` levés par `Salle`, écrits par `SallePostgreSQLRepository` dans la même transaction, plus `pg_notify`. Requête `LireEvenementsSalle` (depuis un `seq`) pour le temps réel ; purge des plus anciens au-delà de 500.
3. **Identifiant public de membre** : `membre_salle.id_public` (tiré par `RandomSource`), `JoueurDansSalle.id` et `Salle.seq` dans le contrat OpenAPI (champs ajoutés, `make openapi-check`), le front en est prévenu.
4. Tests : le ticket (usage unique, expiration, mauvais joueur, jamais journalisé), l'événement par changement, aucun événement si annulé, `seq` sans trou sous concurrence, aucun uuid de joueur dans un événement.

## Étape 2 — Le contrat WebSocket

1. `docs/realtime/protocole.md` figé (fin du brouillon) : enveloppe, `hello`/`welcome`, `room.join`/`room.leave`, `room.snapshot`, `room.event` (`membre.arrive`, `membre.parti`, `membre.renomme`), `room.presence`, `ack`, `error`, `ping`/`pong`, `server.shutdown`, **codes de fermeture** (plage 4000–4999 : ticket invalide, version non supportée, plafond atteint, `hello` trop tardif ; 1001 pour l'arrêt).
2. `docs/realtime/schemas/*.json` (JSON Schema, un fichier par message) et `docs/realtime/examples/` (valides et invalides), rejoués par les tests du back **et** par ceux du front. Une bibliothèque de validation de JSON Schema est ajoutée (choisie et justifiée dans la PR, compatible PHP 8.5).
3. Un test valide chaque message que le serveur peut émettre contre son schéma.

## Étape 3 — Le serveur (fait le 2026-12-20)

Réalisé : `app:realtime:run` (`Shared/Infrastructure/Realtime/ServeurTempsReel`, une connexion = `GestionnaireDeConnexion`), validation de chaque message par son schéma (`ValidateurDeMessages`), un handler par contexte (`MessageHandler`, étiquette `app.realtime.handler` ; `Salle` : `room.join`, `room.leave`) et des tâches de fond (`TacheServeur`, étiquette `app.realtime.tache` ; `Salle` : `DiffuseurDeSalle`, `LISTEN salle` sur une connexion dédiée + relecture de 5 s). `make realtime` démarre le service. Origines autorisées : variable `REALTIME_ORIGINES` (liste séparée par des virgules ; la production doit la poser dans `deploy/.env`, JB-010).

1. Commande Symfony `app:realtime:run` (même image que l'API, service `realtime` de `compose.yaml`, port 18081 déjà réservé) sur `amphp/websocket-server` : `Origin` vérifié (`AllowOriginAcceptor`), 16 Kio par message, plafond de débit par connexion (20 messages par seconde, rafale de 40), 8 connexions par joueur, `hello` sous 5 s avec le ticket, battement de cœur 25 s / coupure à 60 s.
2. Adaptateur `Infrastructure/Realtime/` mince : trame → schéma → commande ou requête sur les **mêmes bus** → diffusion calculée par destinataire (`estMoi`). Aucune règle de salle dans l'adaptateur. Le joueur vient de la connexion (ticket), **jamais du message**.
3. `room.join` : le joueur doit être membre (sinon `error PAS_DANS_LA_SALLE`) ; renvoie les événements manquants ou un instantané ; suit le journal par `LISTEN` + relecture de 5 s ; **présence** diffusée à chaque connexion ou déconnexion.
4. Discipline du processus long (ADR 0003 point 7) : `ConnectionLost` attrapé et commande rejouée une fois (spike), services réinitialisés entre deux messages, mémoire surveillée (sortie propre au-delà de 128 Mo), `SIGTERM` : `server.shutdown` puis fermeture 1001, `stop_grace_period` ≥ 10 s ; le temps réel compte comme une activité du joueur (prolongation, ADR 0007 point 4).
5. Tests : adaptateur avec un **faux client** (sans réseau), quelques tests de bout en bout avec `amphp/websocket-client` (un vrai serveur, un vrai ticket, deux clients : arrivée, renommage, coupure et reprise sans trou, `SIGTERM`), mémoire stable sur 3 000 messages.

## Critères d'acceptation

- Le scénario du « Parcours » passe en bout en bout (test automatisé).
- Aucun uuid de joueur ni ticket dans un message, une réponse ou un journal.
- `make quality` et `make test` verts ; contrat OpenAPI à jour ; schémas et exemples rejoués ; `make openapi-check` vert.
- Le front peut s'abonner à une salle sans trou entre la lecture REST et l'ouverture du WebSocket.

## Hors périmètre

Parties et actions de jeu (JB-008), snapshots de partie et reprise de partie (JB-009), plafonds par salle et nettoyage des fantômes (JB-012), bordure (`/ws` dans Caddy : JB-010), exclusion d'un joueur par l'hôte.
