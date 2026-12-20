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
| [JB-007](tickets/JB-007-serveur-temps-reel-v1.md) | Serveur temps réel v1 en trois étapes (ticket + journal d'événements + identifiant public ; contrat WebSocket et schémas ; serveur) : connexion par ticket, abonnement à la salle, diffusion, reprise, présence, accusés et erreurs ([ADR 0011](adr/0011-evenements-de-salle-entre-api-et-temps-reel.md)) | JB-002, JB-006, JB-013 | fait (2026-12-20, trois étapes) |
| JB-008 | Socle `Jeu` : port `ReglesDuJeu`, agrégat `Partie`, journal d'actions, catalogue `GET /api/v1/jeux`, lancement par l'hôte (`POST /salles/{code}/parties`), vue privée, chronomètres (échéances), test de contrat commun. Le premier jeu est « Dessine des mots » (le morpion n'est plus nécessaire, ADR 0012). **Livré en deux temps** : JB-008.1 (socle `Jeu`, catalogue, contrat commun : fait) puis JB-008.2 (`Salle.partie`, lancement par l'hôte, `POST /salles/{code}/parties` : fait ; la sortie de partie quand on quitte la salle et la fin de partie côté salle viennent avec JB-017) | JB-007 | fait |
| JB-009 | Reprise : numéros de séquence, resynchronisation, snapshot, redémarrage du processus sans perdre de partie | JB-008 | à faire |
| [JB-010](tickets/JB-010-deploiement-et-bordure.md) | Déploiement : image, release, `deploy.sh`, `deploy-smoke`, sauvegardes, bordure (choix A ou B avec le propriétaire) | JB-003 | à faire |
| JB-011 | Deuxième jeu à information cachée (valide la vue privée de bout en bout) | JB-009 | à faire |
| JB-012 | Abus et exploitation : plafonds par connexion et par salle, nettoyage des salles et des invités inactifs, commande de santé en lecture seule | JB-009 | à faire |
| [JB-013](tickets/JB-013-changer-de-pseudo.md) | Changer de pseudo à tout moment, même en salle (`PUT /api/v1/moi/pseudo`, tout ou rien entre `Identite` et `Salle`) | JB-006 | **fait** |

Les deux premiers tickets se jouent **en séance avec le propriétaire** ; le reste peut être confié à des agents un par un, sans parallélisme tant que `Shared` n'est pas posé (JB-004).

## Premier jeu : « Dessine des mots »

Règles : [`docs/jeux/dessine-des-mots.md`](jeux/dessine-des-mots.md). Décisions : [ADR 0012](adr/0012-premier-jeu-dessine-des-mots.md). **Le détail des tâches est dans les issues GitHub** (étiquette `jeu`), une par ligne ci-dessous. Ordre de travail (un seul sous-agent à la fois, l'assistant principal fait le reste) : liste de mots → étapes JB-007 (en parallèle : moteur de dessin du front) → JB-008 → règles et dictionnaire → jeu en direct → écrans du front → essai de bout en bout.

| Ticket | Titre | Dépend de | État |
|---|---|---|---|
| JB-014 | Données : 20 000 mots français pondérés (`data/dessine-des-mots/mots.json`, sources et licences, vérification) | — | fait (2026-12-20, PR #39 ; licence CC BY-SA 4.0 à confirmer par le propriétaire) |
| JB-007.1 | Fondations REST : ticket WebSocket, journal d'événements de salle, identifiant public de membre | JB-006, JB-013 | fait (2026-12-20 : journal et identifiant public, puis ticket WebSocket) |
| JB-007.2 | Contrat WebSocket : protocole figé, JSON Schema, exemples | JB-007.1 | fait (2026-12-20) |
| JB-007.3 | Serveur temps réel (`app:realtime:run`), reprise, présence | JB-007.2 | fait (2026-12-20) |
| JB-015 | Dictionnaire pondéré : chargement, poids en base, tirage de 3 mots, `app:mots:verifier` (lancée par `make quality`, donc par la CI) et `app:mots:exporter` | JB-014 | fait |
| JB-008 | Socle `Jeu` (ligne plus haut) : JB-008.1 et JB-008.2 faits | JB-007.3 | fait |
| JB-016 | Règles pures de « Dessine des mots » : phases, barème, devinettes, validation du dessin, vues privées. Le choix volontaire d'un mot est annoncé par l'événement privé `mot.choisi {mot, automatique}` ; **compter ce choix** (`ChoisirMotCommand`, jamais pour `automatique: true`) est fait avec JB-017, qui sait réagir aux événements d'une action | JB-008, JB-015 | fait |
| JB-017 | « Dessine des mots » en direct. **Livré en deux temps** : JB-017.1 (fait) : le départ d'un membre sort un joueur de la partie, la fin de partie libère la salle (`partie.terminee`), le mot choisi pèse plus lourd, notification `partie`, purge des parties anciennes, échéance à la milliseconde ; JB-017.2 (fait) : messages `game.*` (`game.join`, `game.leave`, `game.action`, `game.snapshot`, `game.event`, `game.dessin`, contrat dans `docs/realtime/`), échéances sondées par le serveur, relais du dessin, reprise par un nouveau `game.join`, essai à trois clients où le mot ne sort jamais avant la révélation | JB-016 | fait |

## Hors périmètre (noté, non traité)

- Comptes avec e-mail ou connexion externe, historique et classements durables.
- Application mobile native, notifications push.
- Chat texte ou vocal entre joueurs.
- Plusieurs processus temps réel (bus de messages).

## Définition de « terminé » d'un ticket

Voir le skill `/jeux-dev` (Definition of Done) : tests verts, `make quality` vert, contrat régénéré et relu si l'API ou le protocole a bougé, ADR et documentation à jour, PR décrite.
