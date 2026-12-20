# Feuille de route de `jeux-back`

Suivi vivant. Cadrage du 2026-12-19. **À lire par tout agent qui reprend le projet**, dans cet ordre : `CLAUDE.md`, `docs/adr/README.md`, ce fichier, `docs/questions-ouvertes.md`, puis le ticket en cours dans `docs/tickets/`.

Règles : un ticket = une branche = une PR ; on coche ici dans la même PR ; un bug vu en passant est noté sous « Hors périmètre » et non corrigé en douce ; le front a sa feuille de route (`JF-xxx` dans `../jeux-front/docs/roadmap.md`) et les deux avancent par le **contrat** : le back publie, le front fige.

## Suivi sur GitHub

Les tickets **ouverts** (étiquette `ticket`) et les **questions au propriétaire** (étiquette `à trancher`, `bloquant` quand un ticket attend la réponse) sont aussi des [issues](https://github.com/kcharignon/jeux-back/issues), pour décider plus facilement : un commentaire « OK » accepte le défaut proposé. **Le fichier reste la source de vérité** (`docs/tickets/`, `docs/questions-ouvertes.md`) : une décision prise dans une issue est reportée dans le fichier, puis l'issue est fermée. Le front a les siennes ([issues](https://github.com/kcharignon/jeux-front/issues)).

## Ordre d'exécution

| Ticket | Titre | Dépend de | État |
|---|---|---|---|
| [JB-001](tickets/JB-001-cadrage-avec-le-proprietaire.md) | Cadrage : valider les ADR proposés et trancher les questions bloquantes | — | à faire |
| [JB-002](tickets/JB-002-spike-serveur-websocket-php.md) | Spike : choisir le serveur WebSocket PHP et mesurer la mémoire | JB-001 | **fait** (choix : `amphp/websocket-server` 4, voir `docs/realtime/spike-resultats.md`) |
| [JB-003](tickets/JB-003-squelette-docker-qualite-ci.md) | Squelette : Symfony, Docker de dev, `make`, qualité, CI | JB-001 | **fait** (PR en attente de relecture) |
| [JB-004](tickets/JB-004-socle-shared.md) | Socle `Shared` : bus de commandes et de requêtes, `Clock`, `UuidGenerator`, `RandomSource`, écouteur d'erreurs `{error:{message}}`, `GET /api/v1/health`, contrat nelmio vérifié, faux serveur `make mock`, doubles de test | JB-003 | **fait** (PR en attente de relecture) |
| [JB-005](tickets/JB-005-identite-joueur-uuid.md) | `Identite` : joueur temporaire par pseudo, uuid v7, authentificateur `Bearer`, durée de vie 8 h prolongée, `GET /moi`, plafonds (contrat : `docs/api/openapi.json`) | JB-004 | **fait** (branche `feat/jb-005-identite-joueur`) |
| [JB-006](tickets/JB-006-salle-creer-rejoindre-quitter.md) | `Salle` : créer une salle, la rejoindre par code ou lien (idempotent, reprise de place), quitter, lire la salle, expiration 8 h, purge (REST, contrat : `docs/api/openapi.json`) | JB-005 | **fait** (branche `feat/jb-006-salle`) |
| [JB-007](tickets/JB-007-serveur-temps-reel-v1.md) | Serveur temps réel v1 en trois étapes (ticket + journal d'événements + identifiant public ; contrat WebSocket et schémas ; serveur) : connexion par ticket, abonnement à la salle, diffusion, reprise, présence, accusés et erreurs ([ADR 0011](adr/0011-evenements-de-salle-entre-api-et-temps-reel.md)) | JB-002, JB-006, JB-013 | à faire (conception écrite) |
| JB-008 | `Game` : port `GameRules`, journal d'actions, premier jeu traceur (morpion), vue privée, test de contrat commun | JB-007 | à faire |
| JB-009 | Reprise : numéros de séquence, resynchronisation, snapshot, redémarrage du processus sans perdre de partie | JB-008 | à faire |
| [JB-010](tickets/JB-010-deploiement-et-bordure.md) | Déploiement : image, release, `deploy.sh`, `deploy-smoke`, sauvegardes, bordure (choix A ou B avec le propriétaire) | JB-003 | à faire |
| JB-011 | Deuxième jeu à information cachée (valide la vue privée de bout en bout) | JB-009 | à faire |
| JB-012 | Abus et exploitation : plafonds par connexion et par salle, nettoyage des salles et des invités inactifs, commande de santé en lecture seule | JB-009 | à faire |
| [JB-013](tickets/JB-013-changer-de-pseudo.md) | Changer de pseudo à tout moment, même en salle (`PUT /api/v1/moi/pseudo`, tout ou rien entre `Identite` et `Salle`) | JB-006 | **fait** |

Les deux premiers tickets se jouent **en séance avec le propriétaire** ; le reste peut être confié à des agents un par un, sans parallélisme tant que `Shared` n'est pas posé (JB-004).

## Hors périmètre (noté, non traité)

- Comptes avec e-mail ou connexion externe, historique et classements durables.
- Application mobile native, notifications push.
- Chat texte ou vocal entre joueurs.
- Plusieurs processus temps réel (bus de messages).

## Définition de « terminé » d'un ticket

Voir le skill `/jeux-dev` (Definition of Done) : tests verts, `make quality` vert, contrat régénéré et relu si l'API ou le protocole a bougé, ADR et documentation à jour, PR décrite.
