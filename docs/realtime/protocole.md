# Protocole temps réel (BROUILLON)

**Statut : brouillon de la préparation du terrain.** À figer par JB-007, avec les JSON Schema dans `docs/realtime/schemas/`. Le back possède ce contrat (ADR 0005) ; le front en fige une copie à un commit précis. Ne rien implémenter qui s'écarte de ce document sans le modifier d'abord, dans le même commit.

## Transport

- `wss://soiree-jeux.kantin.eu/ws`, un message = une trame texte JSON, UTF-8, 16 Kio au plus côté client.
- Poignée de main : l'en-tête `Origin` doit être `https://soiree-jeux.kantin.eu`, sinon refus. L'uuid du joueur (`Authorization: Bearer`) n'est pas accepté ici : seul le ticket l'est.
- Premier message du client dans les 5 secondes : `hello` avec le ticket (ADR 0007). Sinon fermeture.

## Enveloppe

| Champ | Sens |
|---|---|
| `v` | Version du protocole (entier). |
| `type` | Nom stable du message (minuscules, points pour les familles : `room.join`). |
| `id` | Fourni par le client pour les intentions : sert d'accusé et d'idempotence. |
| `seq` | Numéro croissant sans trou, côté serveur, par salle (événements de salle) ou par partie (événements de jeu). |
| `payload` | Objet borné par le schéma du `type`. |

## Messages (catalogue de départ, à compléter par JB-007 et JB-008)

| Sens | Type | Rôle |
|---|---|---|
| C → S | `hello` | Ouvre la session avec le ticket et la dernière séquence connue par salle. |
| S → C | `welcome` | Confirme l'identité du joueur et la version du protocole retenue. |
| C → S | `room.join` / `room.leave` | Entrer dans une salle déjà créée en REST, ou la quitter. |
| S → C | `room.snapshot` | Vue complète de la salle pour CE joueur (reprise, premier abonnement). |
| S → C | `room.event` | Un joueur arrive, part, se déconnecte, se reconnecte ; la partie démarre. |
| C → S | `game.action` | Une intention de jeu (le contenu dépend du jeu, validé par le schéma du jeu). |
| S → C | `game.snapshot` | Vue complète de la partie pour CE joueur. |
| S → C | `game.event` | Un événement de jeu **calculé pour ce destinataire** (public ou privé). |
| S → C | `ack` | Accuse réception d'une intention (même `id`). |
| S → C | `error` | Refus d'une intention (même `id`, `code` stable en majuscules : `PAS_TON_TOUR`, `ACTION_ILLEGALE`, `SALLE_PLEINE`, `TROP_DE_REQUETES`, `VERSION_NON_SUPPORTEE` ; en français, comme l'API REST, ADR 0002 point 8). |
| S ↔ C | `ping` / `pong` | Vie de la connexion (toutes les 25 s côté serveur). |
| S → C | `server.shutdown` | Arrêt annoncé : le client se reconnecte avec attente croissante et un peu d'aléa. |

## Règles

1. Une intention rejouée (même `id`) renvoie le même accusé et n'a aucun effet de plus.
2. Un trou dans `seq` ou une reconnexion : le client envoie son dernier `seq` ; le serveur renvoie les événements manquants ou un `snapshot` complet qui **remplace** l'état local.
3. Aucun message ne porte l'état complet d'une partie ni la graine d'aléa : seulement la vue du destinataire.
4. Codes de fermeture : à lister par JB-007 (ticket invalide, version non supportée, plafond atteint, arrêt du serveur).
5. Évolution : champ facultatif ou nouveau type = compatible ; sinon nouveau `v` et période de double service.

## Exemples

Les exemples de messages valides et invalides (un fichier par type) vivent dans `docs/realtime/examples/` ; ils sont rejoués par les tests du back **et** par ceux du front.
