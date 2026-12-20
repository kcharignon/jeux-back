# Architecture Decision Records

Décisions d'architecture de `jeux-back`. **À relire avant de développer.** Format : [0000-template.md](0000-template.md). Une décision remplacée n'est jamais supprimée : on passe son statut à `Superseded by …`.

Statuts au 2026-12-19 : l'ADR 0001 reflète ce que le propriétaire a décidé. Les autres sont des **propositions** écrites pendant la préparation du terrain, avant tout code : le premier agent les fait valider ou amender par le propriétaire (ticket JB-001), puis les passe en `Accepted`.

| N° | Titre | Statut |
|---|---|---|
| [0001](0001-deux-depots-un-sous-domaine.md) | Deux dépôts distincts, un sous-domaine, un hébergeur partagé | Accepted |
| [0002](0002-architecture-hexagonale-cqrs.md) | Architecture hexagonale, DDD, CQRS, contextes étanches | Proposed |
| [0003](0003-temps-reel-serveur-autoritaire.md) | Temps réel : WebSocket, serveur autoritaire, même code, processus séparé | Accepted |
| [0004](0004-moteur-de-regles-et-journal-d-actions.md) | Moteur de règles pur et déterministe, journal d'actions, vue privée | Proposed |
| [0005](0005-protocole-temps-reel-et-contrat.md) | Protocole temps réel versionné, contrat en JSON Schema | Proposed |
| [0006](0006-api-rest-v1.md) | API REST `/api/v1`, erreurs en codes, contrat OpenAPI versionné | Proposed |
| [0007](0007-identite-et-sessions.md) | Identité des joueurs : invités temporaires, uuid v7 gardé par le front, ticket WebSocket | Accepted (2026-12-19, propriétaire) |
| [0008](0008-tests-et-garde-fous.md) | Pyramide de tests et garde-fous qualité | Proposed |
| [0009](0009-deploiement-et-hebergement-partage.md) | Déploiement par release, bordure partagée, hébergement avec un autre projet | Proposed |
| [0010](0010-pile-technique-et-environnement-docker.md) | Pile technique (Symfony, PostgreSQL) et environnement de développement Docker | Accepted (2026-12-19, propriétaire) |
| [0012](0012-premier-jeu-dessine-des-mots.md) | Premier jeu « Dessine des mots » : mots pondérés (JSON + poids en base), dessin rejoué par les clients | Accepted (2026-12-20, propriétaire) |
| [0011](0011-evenements-de-salle-entre-api-et-temps-reel.md) | Événements de salle : journal en base, `LISTEN/NOTIFY`, identifiant public de membre | Accepted |

## Règles de maintenance

- Une décision d'architecture nouvelle = un nouvel ADR (numéro suivant) dans le même commit que le code qui l'applique.
- Changer une convention = mettre à jour l'ADR, `CLAUDE.md`, le skill concerné et `docs/roadmap.md` ensemble.
