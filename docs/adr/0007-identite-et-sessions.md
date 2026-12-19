# 0007 — Identité des joueurs : invités d'abord, jeton en mémoire, ticket WebSocket

- **Statut** : Proposed (la question « comptes ou invités » est dans `docs/questions-ouvertes.md`, Q3)
- **Date** : 2026-12-19
- **Liens** : [0005](0005-protocole-temps-reel-et-contrat.md), [0006](0006-api-rest-v1.md), `jeux-front/docs/adr/0003-session-du-front.md`

## Contexte

Les joueurs sont des proches non techniques qui rejoignent une soirée depuis un lien partagé. Créer un compte avec mot de passe avant de jouer est le meilleur moyen de les perdre. Il faut pourtant une identité fiable pour que « c'est ton tour » ait un sens et qu'on puisse revenir dans sa partie après une coupure.

## Décision

1. **Premier parcours : invité.** Un joueur saisit un **pseudo** (et, pour rejoindre, un **code de salle** ou ouvre un lien d'invitation). Le serveur crée une identité de joueur (`Identity`) sans mot de passe, ni e-mail. Les comptes avec e-mail ou connexion externe sont une évolution (ADR à venir si le propriétaire les veut).
2. **Session** : un **jeton d'accès** court (JWT, environ 1 h) et un **jeton de rafraîchissement** à rotation dans un **cookie `HttpOnly`, `Secure`, `SameSite=Lax`, sans attribut `Domain`** (cookie lié à l'hôte `soiree-jeux.kantin.eu` seulement, il ne part jamais vers un autre sous-domaine). Le front garde le jeton d'accès **en mémoire**, jamais dans `localStorage`, `sessionStorage` ni un cookie lisible par script.
3. **Jetons opaques** (rafraîchissement, ticket, lien d'invitation) : 32 octets aléatoires en base64url, **stockés hachés (SHA-256)**, jamais journalisés. Rejouer un jeton de rafraîchissement déjà consommé révoque la session.
4. **Ticket WebSocket** : `POST /api/v1/realtime/tickets` (authentifié) rend un ticket à **usage unique, valable 30 secondes**, lié au joueur. Le client ouvre `wss://…/ws` puis envoie le ticket dans son **premier message** (`hello`), dans les **5 secondes**, sinon la connexion est fermée. Le ticket n'est **jamais** dans l'adresse (elle finit dans les journaux de la bordure) et le jeton d'accès n'est jamais accepté sur le WebSocket.
5. **Pseudo** : 2 à 20 caractères, espaces normalisés, sans caractère de contrôle, affiché toujours comme du texte (jamais interprété comme du HTML), unique **dans une salle** seulement. Un filtre de mots interdits est une décision du propriétaire, pas un défaut.
6. **Abus** : création d'invité limitée par adresse (préfixe /64 en IPv6), plafond de salles par joueur, nettoyage des identités et des salles inactives (durée à fixer, proposition : 30 jours pour une identité, 24 h pour une salle vide).
7. **Données personnelles** : un pseudo et un identifiant technique, rien d'autre ; pas d'adresse IP stockée au-delà du plafond de débit (compteur en mémoire) ; la suppression d'une identité efface ses parties et ses salles (la liste de ce qu'un joueur possède est tenue à jour et testée, `UserOwnedDataCoverageTest` ou équivalent).

## Conséquences

- Positives : zéro friction pour un proche ; surface d'attaque limitée (pas de mot de passe à voler) ; reprise de partie possible tant que le cookie vit.
- Négatives : un invité qui efface ses cookies perd son identité (il rejoint comme un nouveau joueur) ; pas d'historique ni de classement durable tant qu'il n'y a pas de compte.
- Garde-fou : tests des limiteurs, du ticket (usage unique, expiration, mauvais joueur), de la rotation ; test de bout en bout qu'aucun stockage du navigateur ne contient le JWT.

## Alternatives écartées

- Compte e-mail + mot de passe d'emblée → trop de friction pour le public visé.
- JWT dans l'adresse du WebSocket → fuite dans les journaux.
- Cookie de session classique côté serveur → ADR 0006 impose une API sans état.
