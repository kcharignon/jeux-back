# JB-005 — `Identite` : joueur temporaire par pseudo, uuid v7, authentification `Bearer`

**Type** : fonctionnalité (premier contexte métier). **Dépend de** : JB-004 (`Shared` : bus, `Clock`, `UuidGenerator`, écouteur d'erreurs). **Décision** : ADR 0007 (le front en fige une copie du contrat : `jeux-front/docs/tickets/JF-004-session-joueur-par-uuid.md`). **Contrat** : `docs/api/openapi.json` fait foi, nelmio doit le régénérer **à l'identique** (`make openapi-check`).

## Parcours (geste de joueur)

Un proche ouvre le site pour la première fois, tape son pseudo, c'est tout : il a une identité. Il rafraîchit la page : il retrouve sa place sans rien retaper, même si le champ pseudo affichait autre chose.

## À faire

1. **Domaine** (`src/Identite/Domain/`) : agrégat `Joueur` (`JoueurId` uuid v7, `Pseudo`, `creeLe`, `expireLe`) ; `Joueur::creer()` / `charger()` ; `prolonger(Horloge)` (repousse de 8 h quand il reste moins de 4 h) ; `prolongerJusqua(instant)` ; `estExpire(instant)`. Objet-valeur `Pseudo` (ADR 0007 point 7) : NFC, espaces normalisés, 2 à 20 caractères, rejet des catégories Unicode Cc et Cf, `cle()` = clé de comparaison (casse, accents et caractères invisibles ignorés). `JoueurException::pseudoInvalide()`. Port `JoueurRepository`.
2. **Application** :
   - `CreerJoueurCommand` (id fourni par le controller, qui le tire de `UuidGenerator` v7 ; pseudo) + `CreerJoueurHandler`.
   - `ProlongerJoueurCommand` (règle des 4 h, appelée par l'authentificateur) et `ProlongerJoueurJusquaCommand` (publiée pour le contexte `Salle`, INVARIANT : un joueur membre d'une salle non expirée n'expire jamais avant elle).
   - `LireJoueurCreeQuery` → `JoueurCreeDTO {id, pseudo, expireLe}` ; `LireMoiQuery` → `MoiDTO {pseudo, salleCourante: SalleCouranteDTO|null}` ; `AuthentifierJoueurQuery` (pour la sécurité). Ports de lecture `JoueurLoader` et `SalleCouranteLoader` (ce dernier est adapté vers `Salle` dans `Infrastructure/Acl/`, qui pose la requête publiée par `Salle`, JB-006 ; **`Identite` n'importe jamais `Salle`**, il a son propre `SalleCouranteDTO` de même forme).
3. **Infrastructure** : table `joueur (id uuid pk, pseudo text, cree_le, expire_le)` + index sur `expire_le` (migration compatible avec la version précédente) ; `JoueurPostgreSQLRepository`, `JoueurPostgreSQLLoader` (filtre `expire_le > maintenant`) ; **authentificateur Symfony Security** `Authorization: Bearer <uuid>` : format invalide, inconnu ou expiré donnent **le même** `401 NON_AUTHENTIFIE`, sans différence de temps observable ; l'utilisateur courant (`JoueurAuthentifie`, `#[CurrentUser]`) porte `id` et `pseudo`.
4. **HTTP** : `CreerJoueurApiController` (`POST /api/v1/joueurs`, `201` + `Location: /api/v1/moi` + `JoueurCreeDTO`), `LireMoiApiController` (`GET /api/v1/moi`). `#[OA\…]` identiques au contrat. Limiteurs de débit (ADR 0007 point 9), `Retry-After` sur `429`, `Cache-Control: no-store` sur tout `/api/v1` sauf `health`, `Authorization` jamais journalisé (processeur de journal + masquage dans les rapports d'exception).
5. **Documentation** : coche JB-005 dans `docs/roadmap.md`, régénère `docs/api/openapi.json` (aucun écart attendu avec le brouillon ; sinon, dis lequel et pourquoi dans la PR et préviens le front).

## Tests

- Domaine pur : `Pseudo` (longueurs, Cc, Cf, NFC, espaces, clé de comparaison : `Léa` = `lea` = `LEA` = `Lé​a` avec zéro-largeur), `Joueur` (prolongation, expiration).
- Handlers en unitaire avec `JoueurInMemoryRepository`, `FrozenClock`, `ControlledUuidGenerator`. Loaders en `tests/Identite/OutputAdapter/` sur la vraie base, données créées par builders.
- Controllers : doubles de bus, statuts et clés JSON ; `401` identique pour inconnu, expiré et mal formé ; **aucune réponse hormis `201 /joueurs` ne contient l'uuid** (test de balayage de toutes les réponses) ; `no-store` présent.
- Un test de bout en bout : créer, relire `/moi`, avancer l'horloge au-delà de l'expiration, `401`.

## Critères d'acceptation (gestes de joueur)

- Un proche tape un pseudo : il reçoit un identifiant et `GET /moi` le reconnaît ; sans identifiant, ou avec un identifiant d'hier, il est refusé de la même façon.
- Un pseudo vide, d'un caractère, de 21 caractères ou contenant un caractère invisible de formatage est refusé avec `PSEUDO_INVALIDE`.
- `make quality` et `make test` verts, `make openapi-check` vert sans écart.

## Réalisé (2026-12-20)

Fait comme décrit ; les points qui ne se déduisent pas du code :

- **Contrat** : aucun écart, `make openapi-check` est vert (3 opérations codées, 4 « à venir » pour JB-006). Deux précisions de texte seulement : un `pseudo` **absent** du corps (ou d'un autre type que du texte) est un **400 `REQUETE_INVALIDE`** (le schéma le déclare obligatoire) ; un pseudo présent mais refusé par le domaine est un **422 `PSEUDO_INVALIDE`**. Le schéma du corps s'appelle `CreerJoueurCorps`.
- **Sécurité** : deux pare-feux (`public` : `health` et `POST /joueurs`, sans authentification ; `api` : tout le reste de `/api/`, sans état, authentificateur `UuidAuthenticator`). Le routeur répond avant la sécurité : une route ou une méthode inconnue donne 404 ou 405 même sans identifiant (les routes sont publiques, dans le contrat). L'identifiant d'utilisateur de Symfony est une **empreinte** de l'uuid (elle finit dans des jetons et des journaux), jamais l'uuid.
- **Anti-fuite** : `MasqueSecretsProcessor` masque les uuid et les en-têtes `Bearer` dans tout journal ; `zend.exception_ignore_args = On` en production (les arguments d'une trace ne portent plus l'uuid) ; un test balaie des réponses de toute nature et vérifie que l'uuid n'est que dans la réponse de `POST /joueurs`.
- **Plafonds** (`rate_limiter.yaml`) : `creation_joueur` 30 par minute par adresse (IPv6 : par préfixe /64, `CleAdresse`), `api_authentifie` 60 par minute par joueur ; `health` jamais limitée. Les compteurs vivent dans PostgreSQL (table `cache_items`, pool `cache.rate_limiter`) sous verrou (`LOCK_DSN=flock`, valable pour un seul processus PHP ; à revoir si JB-010 passe à plusieurs). **Derrière la bordure Caddy, renseigner `TRUSTED_PROXIES`** (JB-010), sinon toutes les requêtes ont l'adresse de la bordure et se comptent ensemble.
- **Persistance** : DBAL direct (`JoueurPostgreSQLRepository`, `ON CONFLICT` pour l'écriture), l'ORM ne sert qu'au middleware transactionnel du bus. Instants en UTC, `timestamp(6)` (`InstantSql`).
- **Provisoire (remplacé en JB-006)** : un chargeur qui rendait toujours « aucune salle » ; l'adaptateur `Infrastructure/Acl/SalleCouranteAcl` pose maintenant la requête publiée par `Salle`. `JoueurAuthentifie` (le joueur du jeton, `#[CurrentUser]`) vit dans `Shared/Infrastructure/Http/` : les controllers de `Salle` l'utilisent sans importer `Identite`.
- **Bogue évité par un test** : le `$` de fin d'une expression régulière accepte un retour à la ligne final ; l'uuid est ancré avec le modificateur `D` dans `JoueurId` et `UuidAuthenticator`.
- Le seuil de couverture passe à 99,18 %.

## Hors périmètre

Changement de pseudo en place (refusé, ADR 0007 point 3), aperçu public d'une salle, identifiant public opaque (JB-007), purge planifiée (JB-012).
