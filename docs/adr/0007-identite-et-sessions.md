# 0007 — Identité des joueurs : invités temporaires, uuid v7 gardé par le front, ticket WebSocket

- **Statut** : Accepted (décision du propriétaire du 2026-12-19, qui **remplace** la proposition initiale « JWT en mémoire + cookie de rafraîchissement » ; Q3 tranchée : pas de compte)
- **Date** : 2026-12-19
- **Liens** : [0005](0005-protocole-temps-reel-et-contrat.md), [0006](0006-api-rest-v1.md), `docs/api/openapi.json`, `jeux-front/docs/adr/0003-session-du-front.md`

## Contexte

Les joueurs sont des proches non techniques qui rejoignent une soirée depuis un lien partagé. Créer un compte avant de jouer est le meilleur moyen de les perdre. Il faut pourtant une identité pour que « c'est ton tour » ait un sens et qu'un joueur retrouve sa place après un rafraîchissement ou une coupure. Tout est **temporaire** : une salle vit moins de 8 h, il n'y a rien à conserver au-delà.

## Décision

1. **Pas de compte.** Un joueur saisit un **pseudo**. Le serveur crée un joueur temporaire (`POST /api/v1/joueurs`), sans mot de passe ni e-mail. Rejoindre une salle se fait par son **code** (lien d'invitation `…/salle/{code}`), pas par un jeton d'invitation.
2. **Identifiant : un uuid v7 généré par le serveur** (`UuidGenerator` injecté), rendu **une seule fois** à la création. Le front le garde dans le **`localStorage`** et l'envoie dans `Authorization: Bearer <uuid>` sur chaque appel. **Pas de JWT, pas de cookie, pas de rafraîchissement** : l'API est sans état et le serveur n'a qu'une table de joueurs. L'uuid est le **seul justificatif** :
   - il n'apparaît **jamais** dans une réponse destinée à un autre joueur (une salle montre les pseudos, jamais les identifiants) ;
   - jamais dans une adresse, un journal, un message d'erreur ni une réponse d'erreur ;
   - il est comparé à la base par l'identifiant ; un uuid mal formé, inconnu ou expiré donne le même `401 NON_AUTHENTIFIE` (pas de différence observable).
3. **Retrouver sa place.** `GET /api/v1/moi` rend le pseudo et la **salle courante complète** (un seul appel au rafraîchissement) ; `POST /api/v1/salles/{code}/rejoindre` est **idempotent** : un joueur déjà membre retrouve sa place avec **le pseudo qu'il y porte**, quel que soit le `pseudo` que le front aurait envoyé. **Amendé le 2026-12-20 (demande du propriétaire, JB-013) : le pseudo se change à tout moment, même en salle**, par `PUT /api/v1/moi/pseudo` ; la resynchronisation entre `Identite` et `Salle` se fait en une transaction par un port adapté (`PseudoDansSalle` → `ChangerPseudoMembreCommand`), tout ou rien ; l'unicité dans la salle reste la règle (hors soi-même). `creer` et `rejoindre` acceptent un `pseudo` **facultatif propre à la salle** : en cas de `PSEUDO_DEJA_PRIS`, le front redemande un pseudo et rappelle `rejoindre`, sans créer de nouveau joueur. Une salle expirée ou supprimée ne revient jamais comme salle courante ; un joueur expiré n'est plus membre de rien.
4. **Durée de vie** : une salle vit **8 h** depuis sa création. Un joueur vit 8 h, **repoussées de 8 h** par une requête authentifiée quand il lui reste moins de 4 h (au plus une écriture toutes les 4 h par joueur actif). **Invariant** : un joueur membre d'une salle non expirée n'expire jamais avant elle (créer ou rejoindre repousse le joueur au moins jusqu'à la fin de la salle, par un port du contexte `Salle` adapté vers `Identite` ; le temps réel, JB-007, compte la connexion comme une activité). Chaque lecture filtre sur `expire_le` : l'exactitude ne dépend pas du nettoyage. Une commande (`app:purger-expires`) supprime ce qui a expiré ; sa planification est le ticket JB-012.
5. **Stockage : PostgreSQL**, pas Redis. Raisons : déjà dans la pile (ADR 0010), les transactions et les contraintes d'unicité portent « salle pleine » et « pseudo unique dans la salle » sans script ni verrou à la main, aucun conteneur de plus sur un petit serveur partagé, et les mêmes tables serviront au journal d'actions des jeux (ADR 0004). La durée de vie est une colonne `expire_le` + la purge. L'accès passe par des ports (`Repository`, `Loader`) : passer à Redis plus tard ne toucherait que l'infrastructure.
6. **Ticket WebSocket** : `POST /api/v1/realtime/tickets` (authentifié par l'uuid) rend un ticket opaque (32 octets aléatoires en base64url, **stocké haché SHA-256**, jamais journalisé), à **usage unique, valable 30 secondes**, lié au joueur. Le client ouvre `wss://…/ws` puis envoie le ticket dans son **premier message** (`hello`), dans les **5 secondes**, sinon la connexion est fermée. L'uuid n'est **jamais** accepté sur le WebSocket ni mis dans son adresse.
7. **Pseudo** : 2 à 20 caractères après normalisation **Unicode NFC**, espaces normalisés (bords retirés, répétitions réduites), **sans caractère de contrôle (Cc) ni de formatage (Cf : zéro-largeur, marques bidirectionnelles)**, affiché toujours comme du texte (jamais interprété comme du HTML), unique **dans une salle** en ignorant la casse, les accents et les caractères invisibles (« Léa » et « lea » sont le même pseudo). La clé de comparaison est calculée par un objet-valeur du domaine, jamais par la base. Un filtre de mots interdits est une décision du propriétaire (Q10, non au départ).
8. **Un joueur est dans une seule salle à la fois** : créer ou rejoindre une salle fait quitter la précédente, dans la même transaction (si la nouvelle refuse le joueur, rien ne change).
9. **Abus** (valeurs de départ, à ajuster par mesure) : création de joueur **30 par minute par adresse** (préfixe /64 en IPv6 ; huit amis sur le même Wi-Fi arrivent ensemble), lecture d'une salle 60 par minute par joueur (le front relit toutes les 3 s tant que le temps réel n'existe pas), autres routes authentifiées 60 par minute par joueur, création de salle plafonnée par joueur, **essais de code inconnu 30 par 10 minutes par adresse** (un code de 6 caractères est une salle, pas un secret : on freine l'énumération), plafond de joueurs par salle (8). Tout `429` porte `Retry-After`.
10. **Réponses** : `Cache-Control: no-store` sur tout `/api/v1` sauf `health` ; l'en-tête `Authorization` n'est jamais journalisé (journaux d'accès de la bordure, rapports d'exception, traces).
11. **Données personnelles** : un pseudo et un identifiant technique, rien d'autre ; pas d'adresse IP stockée au-delà du compteur du limiteur ; l'expiration d'un joueur efface ses appartenances (la liste de ce qu'un joueur possède est tenue à jour et testée, `DonneesDuJoueurCouvertesTest` ou équivalent).

## Conséquences

- Positives : zéro friction pour un proche ; aucun mot de passe à voler ; reprise après rafraîchissement ou coupure par le seul uuid ; back sans état ni cookie, donc pas de CORS ni de CSRF à gérer pour l'identité.
- Négatives : l'uuid dans le `localStorage` est lisible par tout script qui s'exécuterait dans la page (XSS) : qui le vole **joue à la place du joueur** jusqu'à son expiration. Risque **accepté par le propriétaire** car les données sont temporaires et sans valeur ; il se réduit côté front par la CSP stricte, un affichage des pseudos toujours en texte et aucune dépendance de script tierce. Un joueur qui vide son navigateur, ou qui rouvre le lien dans un autre navigateur (celui d'une messagerie par exemple), devient un **nouveau joueur** : son ancienne place reste occupée (« joueur fantôme ») jusqu'à l'expiration de la salle. À traiter avec la présence du temps réel (JB-007) : membre inactif libéré, ou exclusion par l'hôte (à décider avec le propriétaire). Pas d'historique durable.
- Garde-fou : tests du limiteur, de l'expiration et de la prolongation, de `401` identique pour inconnu et expiré, de l'absence d'uuid dans toute réponse d'un autre joueur, de l'idempotence de `rejoindre`, du ticket (usage unique, expiration, mauvais joueur).

## Amendement (JB-013, 2026-12-20)

Le pseudo n'est plus figé : voir le point 3. Conséquences : (1) `JoueurRepository::trouverActif` verrouille la ligne du joueur (`FOR UPDATE`) pour que la prolongation de durée de vie ne réécrive pas un ancien pseudo ; (2) ordre des verrous : la salle, puis le joueur ; (3) côté front, le pseudo d'un membre n'est pas une clé durable.

## Mise en œuvre (JB-005, 2026-12-20)

- Deux pare-feux Symfony sans état : `public` (`health` et `POST /api/v1/joueurs`) et `api` (le reste de `/api/`, authentificateur `UuidAuthenticator`, `access_control` exigeant un joueur). Le routeur répond avant la sécurité (404, 405).
- L'identifiant d'utilisateur Symfony est une **empreinte** (16 premiers caractères du SHA-256) de l'uuid : il apparaît dans des jetons et des journaux, l'uuid jamais. `MasqueSecretsProcessor` masque en plus tout uuid et `Bearer …` d'un journal ; `zend.exception_ignore_args = On` en production.
- Les plafonds (point 9) sont comptés par `EcouteurLimiteDebit` (Rate Limiter Symfony, fenêtre glissante), compteurs dans la table `cache_items` de PostgreSQL, sous verrou `flock` (un seul processus PHP). Derrière la bordure, `TRUSTED_PROXIES` doit lister ses adresses (JB-010), sinon la clé « adresse » est celle de la bordure.
- Un corps sans `pseudo` ou de mauvais type est un `400 REQUETE_INVALIDE` ; un pseudo refusé par le domaine, un `422 PSEUDO_INVALIDE`.

## Alternatives écartées

- JWT d'accès en mémoire + jeton de rafraîchissement en cookie `HttpOnly` (proposition initiale) → plus sûr contre le vol par script, mais plus de pièces (rotation, cookie, CORS/CSRF) pour des données sans valeur ; le propriétaire préfère un uuid stocké par le front.
- Compte e-mail + mot de passe → trop de friction pour le public visé.
- Redis pour la durée de vie native (`EXPIRE`) → un service de plus, et il faudrait des scripts atomiques pour la capacité et l'unicité des pseudos ; voir le point 5.
- Uuid choisi par le front → le serveur ne maîtrise plus l'unicité ni la version ; refusé.
