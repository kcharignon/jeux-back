# JB-004 — `Shared` : bus, horloge, identifiants, aléa, erreurs JSON, `health`, contrat nelmio

**Type** : fondation. **Dépend de** : JB-003 (squelette). **Décisions** : ADR 0002 (CQRS, injection du temps et de l'aléa), ADR 0006 (erreurs en codes, contrat OpenAPI), ADR 0008 (doubles de test).

## Parcours (geste de développeur et de front)

Un développeur ajoute un cas d'usage sans rien câbler : il écrit une commande et son handler, un controller qui n'appelle qu'un bus. Le front, lui, n'attend pas le back : `make mock` lui donne en une commande un faux serveur qui répond d'après le contrat.

## Fait

1. **Bus** (`src/Shared/Application/Bus/`, `Infrastructure/Bus/`) : `CommandBusInterface::dispatch()` (bus `command.bus`, **transactionnel** : middleware `doctrine_transaction`) et `QueryBusInterface::ask()` (bus `query.bus`, sans transaction), marqueurs `CommandInterface` / `QueryInterface`. L'exception d'un handler remonte **telle quelle** (l'enveloppe `HandlerFailedException` de Messenger est retirée). Un message sans handler échoue au lieu d'être avalé. Prouvé par un test sur la vraie base : une commande qui crée une table puis lève une exception métier n'a rien écrit (le DDL de PostgreSQL est transactionnel).
2. **Temps, identifiants, aléa** (`Shared/Domain/Interface/`) : `Clock::maintenant()` (UTC), `UuidGenerator::generer()` (uuid v7), `RandomSource::entierEntre()` / `melanger()`, `EventDispatcher::dispatch()` ; implémentations `SystemClock`, `SymfonyUuidGenerator`, `SecureRandomSource` (aléa cryptographique), `SymfonyEventDispatcher`.
3. **Exceptions métier** : `ExceptionMetier extends DomainException`, porte un `codeErreur()` stable en majuscules (`SALLE_PLEINE`) ; chaque agrégat aura sa sous-classe `final` à méthodes statiques nommées.
4. **Erreurs JSON** (`Shared/Infrastructure/Http/`) : `EcouteurErreurApi` traduit toute erreur de `/api/` en `{"error":{"message":"CODE"}}` avec le statut du code (`CodeErreur`, **comparé par un test** au schéma `CodeErreur` du contrat). Erreurs HTTP du noyau : route inconnue ou méthode interdite → `REQUETE_INVALIDE` (404, 405), validation d'un corps (422 du noyau) → **400** `REQUETE_INVALIDE` (le contrat réserve 422 aux règles métier), `Retry-After` conservé sur 429. Une erreur inattendue donne `ERREUR_INTERNE` 500 **sans détail** ; la cause va au journal. `EcouteurSansCache` pose `Cache-Control: no-store` sur tout `/api/v1` sauf `health`.
5. **`GET /api/v1/health`** : 204, sans authentification ni base (`HealthApiController`).
6. **Contrat par nelmio** : `config/packages/nelmio_api_doc.yaml` porte tout ce qui est commun (description, serveurs, étiquettes, schémas, réponses d'erreur, sécurité), copié du contrat convenu avec le front ; les **opérations** vivent dans les controllers (`#[OA\…]`). `make openapi` génère `var/openapi.json` ; **`make openapi-check`** (dans `make quality` et la CI) vérifie que chaque opération codée est identique à `docs/api/openapi.json` (comparaison sémantique : `bin/contrat-verifier`, testé), et **annonce** celles du contrat pas encore codées. JB-006 passe le mode en `--complet` (variable `OPENAPI_MODE` du `Makefile`).
7. **Faux serveur** : `make mock` lance Prism (`stoplight/prism:5.14.3`) sur `http://localhost:18082`, d'après `docs/api/openapi.json`, sans base ni code métier ; `make stop` l'arrête. Pour le front : réponses d'exemple du contrat, `Prefer: code=409` pour provoquer une erreur.
8. **Doubles de test** (`tests/Helper/`) : `FrozenClock`, `ControlledUuidGenerator`, `SeededRandomSource`, `SpyEventDispatcher`, `SpyCommandBus`, `StubQueryBus`, et `ApiTestCase` (requête de bout en bout par le vrai noyau). Chacun a son test.

## Notes de décision

- **`swagger-php` reste en 6.x** (`zircote/swagger-php ^6.0`, contrainte dans `composer.json`) : la 7.x (sortie le 2026-12-07) déclare obsolète tout l'espace `OpenApi\Attributes` que nelmio 5.14 utilise ; PHPStan (sans baseline) le refuserait à raison. À reprendre quand nelmio passera aux nouveaux attributs.
- **Prism 5.14.3** et non 5.15.x : les 5.15.x plantent au démarrage (`cluster.isPrimary`, vérifié le 2026-12-20).
- **Pas de `ModelTrait::toArray()`** : la sérialisation générique est un piège (ADR 0002, `/jeux-dev`) ; les agrégats auront `charger()` / `creer()` sans base commune. `Shared` ne contient pas de notion métier.
- `health` ne touche pas la base : si elle tombe, c'est `GET /api/v1/moi` qui le dira. JB-010 pourra y ajouter une sonde.

## Critères d'acceptation

- `make test`, `make test-fast`, `make quality` verts ; `make test-couverture` vert (seuil relevé).
- `curl -i http://localhost:18080/api/v1/health` → `204` ; `curl -i http://localhost:18080/api/v1/nimporte` → `404 {"error":{"message":"REQUETE_INVALIDE"}}` avec `Cache-Control: no-store`.
- `make mock` puis `curl -i http://localhost:18082/api/v1/health` → `204`.

## Hors périmètre

Authentification et limiteurs de débit (JB-005), `Retry-After` produit par un limiteur (JB-005), tables et migrations (JB-005).
