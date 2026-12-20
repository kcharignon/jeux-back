---
name: jeux-dev
description: Développer une fonctionnalité du back `jeux-back` (PHP, Symfony, hexagonal + DDD + CQRS). À utiliser pour ajouter un cas d'usage de lecture (Query, QueryHandler, Loader, DTO), d'écriture (Command, Handler), un endpoint `/api/v1`, un agrégat, un port, un test, ou pour savoir si un changement respecte l'architecture et la Definition of Done. À lire en plus de `jeux-temps-reel` pour tout ce qui touche au WebSocket et de `jeux-nouveau-jeu` pour un jeu.
---

# jeux-dev — écrire le code selon les ADR

## 0. Avant toute chose

1. Lire `CLAUDE.md`, puis `docs/adr/README.md` et les ADR concernés : architecture = 0002, temps réel = 0003/0005, jeux = 0004, API = 0006, identité = 0007, tests = 0008, déploiement = 0009, pile et environnement Docker = 0010. En cas de désaccord entre `CLAUDE.md` et un ADR, **l'ADR gagne** ; signale l'écart.
2. Lire le ticket dans `docs/tickets/` et la feuille de route : vérifier qu'il n'est pas déjà fait et ce dont il dépend.
3. Si la tâche impose une décision d'architecture absente des ADR : écrire un nouvel ADR (numéro suivant, modèle `0000-template.md`) **dans le même commit**.
4. Tout tourne dans Docker : passer par `make` (`make help`).
5. Environnement qui ne démarre pas (Docker arrêté, port pris, fichiers `root`, processus long) : `references/environnement-dev.md`.
6. Parcourir `references/pieges.md` (bus transactionnel, Doctrine, PostgreSQL, limiteurs, jetons, tests) : ce sont des erreurs déjà payées ailleurs, à ne pas refaire.

## 1. Règles en bref

- Dépendances : `Infrastructure → Application → Domain`. Un contexte n'importe jamais un autre contexte (port à lui + adaptateur `Infrastructure/Acl/`). `Shared` n'a aucune notion métier d'un contexte.
- Écriture : `Controller ou adaptateur WebSocket → CommandBusInterface::dispatch(Command) → Handler → Domain → Repository`. Lecture : `… → QueryBusInterface::ask(Query) → QueryHandler → Loader → DTO`.
- `QueryHandler` n'appelle **jamais** un `Repository` ; `CommandHandler` n'appelle **jamais** un `Loader` ; une lecture ne modifie pas l'état (créer si absent = une commande puis une requête).
- Un Loader rend des **DTO**, jamais un modèle. Un DTO est `final readonly`, propriétés publiques, sans logique ; tout calcul d'affichage est précalculé par le Loader.
- `ModelTrait::toArray()` (sérialisation générique) n'est **jamais** une sortie HTTP ni WebSocket : il exposerait des champs privés, et pour un jeu, des cartes cachées.
- Langue : code **français sans accent**, sauf termes techniques (ADR 0002 point 8). Modèle : `creer()` pour créer, `charger()` réservé à l'infrastructure et aux builders de test. Identifiants, dates et **aléa** injectés (`UuidGenerator`, `Clock`, `RandomSource`). Un agrégat référence les autres par identifiant. Un cas d'usage charge un agrégat **une seule fois**.
- Controllers : un controller = une route = une action, aucune logique métier, injecter les **interfaces** des bus. Le joueur vient de l'uuid `Bearer` (`#[CurrentUser]`), jamais du corps.
- Jamais de requête Doctrine (QueryBuilder, DQL, SQL) hors `Infrastructure/Repository` et `Infrastructure/Loader`.
- Une nouvelle écriture sur un agrégat modifiable en concurrence appelle la vérification de version (`ETag` / `If-Match`) ou, pour une partie, la séquence attendue (ADR 0004).

## 2. Chemins et noms

| Élément | Chemin | Nom |
|---|---|---|
| Query | `src/{Contexte}/Application/Query/{UseCase}/` | `{UseCase}Query` (`final readonly`, `implements QueryInterface`) |
| QueryHandler | idem | `{UseCase}QueryHandler`, `#[AsMessageHandler(bus: 'query.bus')]` |
| DTO | idem | `{X}DTO` (`final readonly`) |
| Port Loader | `…/Application/Loader/` | `{X}Loader` |
| Impl. Loader | `…/Infrastructure/Loader/` | `{X}PostgreSQLLoader` |
| Command | `…/Application/Command/{UseCase}/` | `{UseCase}Command` + `{UseCase}Handler` |
| Port repository | `…/Domain/Interface/` | `{X}Repository` |
| Impl. repository | `…/Infrastructure/Repository/` | `{X}PostgreSQLRepository` |
| Controller API | `…/Infrastructure/Http/Api/{UseCase}/` | `{UseCase}ApiController` (+ `{UseCase}Payload` / `RequestQuery`) |
| Adaptateur WebSocket | `…/Infrastructure/Realtime/` | un par type de message entrant |
| Exception | `…/Domain/Exception/` | `{Agregat}Exception` + méthodes statiques (`introuvable()`) |
| Doubles de test | `tests/Helper/InMemoryRepository/`, `InMemoryLoader/`, `Builder/` | `{X}InMemoryRepository`, `{X}InMemoryLoader`, `{X}Builder` |

Verbes : `Lire{X}` un élément, `Lister{X}` une collection, `Est{X}` / `A{X}` un prédicat (le handler rend un `bool`). Un prédicat booléen de port est préférable à l'hydratation d'agrégats pour poser une question d'existence ou d'état.

## 3. Recettes

### 3.1 Nouveau cas d'usage de lecture
1. DTO(s) dans `Application/Query/{UseCase}/`. 2. Interface `Application/Loader/{X}Loader`. 3. `Query` + `QueryHandler` (il délègue au Loader, rien d'autre). 4. `Infrastructure/Loader/{X}PostgreSQLLoader` (SQL ou DQL → DTO, aucune hydratation de modèle). 5. Tests : handler + `{X}InMemoryLoader` (bons paramètres transmis, résultat rendu tel quel), Loader sur la base réelle (`tests/*/OutputAdapter/`). 6. `make test quality`.

### 3.2 Nouvel endpoint API
1. La query ou la commande existe. 2. Controller `…ApiController` : `#[Route('/api/v1/…')]`, `#[OA\…]`, entrées par `#[MapRequestPayload]` / `#[MapQueryString]` (`422`), appelle un bus. 3. Liste = `{member, totalItems}` ; écriture = `204` ou `201` + `Location` ; erreurs = codes (`{error:{message:"ROOM_FULL"}}`). 4. Niveau d'accès par route (voter propriétaire) ; une ressource d'un autre est `404` quand son existence est sensible. 5. Test du controller avec doubles de bus : commande construite, statut, clés JSON, `401`, `403`, `404`, `422`. 6. `make openapi` puis relire le diff de `docs/api/openapi.json` ; `make api-doc-validate api-doc-coverage`.

### 3.3 Nouveau cas d'usage d'écriture
1. Modèle + exception si de nouveaux cas d'erreur. 2. Port (`Domain/Interface`) + implémentation. 3. `Command` (DTO `readonly`) + `Handler` (`#[AsMessageHandler]`). 4. Entrée : controller et/ou adaptateur WebSocket qui ne font que `dispatch()`. 5. Test du handler avec `InMemoryRepository`, `FrozenClock`, `SpyEventDispatcher` ; la persistance se teste dans `OutputAdapter`.

### 3.4 Un contexte a besoin d'un autre
Pas d'import direct, pas de requête sur la table d'un autre contexte. Le **producteur** publie un service d'application (`Application/OpenHostService/`, classe concrète `final readonly`, sans règle métier : il expose un cas d'usage existant ; d'écriture il rend un modèle du producteur, de lecture un DTO). Le **consommateur** déclare un port à lui (`Application/Port/`, dans sa langue) et un adaptateur (`Infrastructure/Acl/`, le seul à importer l'autre contexte). Un handler d'écriture n'injecte que des ports d'écriture, un handler de lecture que des ports de lecture.

### 3.5 Une règle que le client ne doit pas pouvoir contourner
Elle vit dans le domaine, jamais dans le front et jamais dans l'adaptateur WebSocket. Le front peut la refléter pour l'ergonomie (griser un bouton) ; le back la fait respecter.

## 4. Definition of Done

- [ ] `make test` vert ; `make quality` vert (PHPStan sans nouvelle entrée de baseline, Deptrac, doc d'API, contrat à jour)
- [ ] `make audit` vert si `composer.json` ou `composer.lock` change
- [ ] Handler : test unitaire (aucune base, aucun noyau) ; Loader / Repository : test sur la vraie base ; controller : test avec doubles de bus
- [ ] Cas d'usage d'écriture : budget SQL mesuré et non dépassé (s'il baisse, le réécrire)
- [ ] Contrat à jour et diff relu : `docs/api/openapi.json` si l'API bouge, `docs/realtime/` (texte + schémas + exemples) si le protocole bouge
- [ ] Nombre reçu (quantité, taille, durée) : borné dans le corps ET dans le modèle ; toute création par joueur ou par salle a un plafond
- [ ] Tout ce que possède un joueur (salles, parties, identité) est effacé à la suppression de son identité, et la liste est testée
- [ ] Aucun secret, jeton, corps de message de jeu, pseudo ou adresse dans les journaux ni les messages d'erreur
- [ ] ADR ajouté ou amendé si une convention a changé ; `CLAUDE.md`, ce skill et la feuille de route dans le même commit
- [ ] PR décrite (Quoi / Vérifié / À relire)

## 5. Interdits

- `Repository` dans un `QueryHandler` ; `Loader` dans un `CommandHandler` ; tester un handler avec la base, le noyau ou une classe d'`Infrastructure`.
- Un `InMemoryLoader` qui rejoue filtre, tri ou jointure (c'est un double idiot).
- Un modèle de domaine ou `toArray()` dans un DTO ou une réponse ; logique métier dans un controller, une entité Doctrine ou l'adaptateur WebSocket.
- `new \DateTimeImmutable()`, `Uuid::v4()`, `random_int()`, `shuffle()`, `rand()` dans le Domain.
- Un import d'un autre contexte hors de `Infrastructure/Acl` ; un port ou un DTO d'un contexte dans `Shared`.
- Injecter les bus concrets au lieu des interfaces.
- Pousser sur `main`, force-push, `--no-verify`, `git add -A` sans relire `git status`, fusionner une PR dont un contrôle n'est pas vert.

## 6. Commits et PR

Un commit par unité logique, message court en français (`feat:`, `fix:`, `docs:`, `chore:`, `refacto:`), **sans `Co-Authored-By`**. Fin de ticket : `git push -u origin <branche>` puis `gh pr create --base main`, description du modèle (Quoi / Vérifié / À relire), sans pied d'attribution, lien donné au propriétaire. Fusion : seulement si le propriétaire l'a autorisée pour ce dépôt **et** que tous les contrôles sont verts ; le déploiement reste à son approbation.
