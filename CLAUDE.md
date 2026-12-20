# CLAUDE.md

Guide d'architecture de `jeux-back`, le back PHP de **Soirée jeux** : des jeux de société en ligne, en temps réel, entre proches, servis sur `https://soiree-jeux.kantin.eu`.

**État (2026-12-20) : squelette (JB-003), socle `Shared` (JB-004) contextes `Identite` (JB-005 : joueur par pseudo, uuid v7, authentification `Bearer`, limiteurs de débit) et `Salle` (JB-006 : créer, rejoindre, quitter, lire une salle, purge) posés ; les 11 opérations du contrat existent (dont `PUT /api/v1/moi/pseudo` : changer de pseudo même en salle, JB-013).** Symfony, Docker, `make`, garde-fous qualité, CI, bus, erreurs JSON, `GET /api/v1/health`, contrat vérifié (`make openapi-check`) et faux serveur (`make mock`) existent ; le contrat de l'API est dans `docs/api/openapi.json`. Le serveur temps réel v1 existe (JB-007 : ticket, journal, contrat WebSocket figé dans `docs/realtime/`, `app:realtime:run`, `make realtime`) ; socle `Jeu` posé (JB-008 : `ReglesDuJeu`, `Partie` rejouable, catalogue `GET /api/v1/jeux`, lancement par l'hôte `POST /api/v1/salles/{code}/parties`, `Salle.partie`) ; « Dessine des mots » (JB-015 à JB-017 : dictionnaire pondéré, règles pures, messages `game.*` en direct) joue de bout en bout côté back ; prochains tickets : le front de jeu (JF-007, JF-016, JF-017). Démarrage : `README.md`, skill `/jeux-demarrage`.

## Le projet en bref

- **Produit** : plusieurs joueurs se retrouvent dans une salle, choisissent un jeu de société et jouent ensemble en direct, depuis un téléphone ou un ordinateur. Les joueurs sont des proches du propriétaire, **pas des techniciens** : le produit se juge au premier essai d'un proche, seul, sans explication (skill `/jeux-po`).
- **Deux dépôts distincts**, chacun autonome : `jeux-back` (ici : API JSON + serveur temps réel WebSocket, PHP) et `jeux-front` (SPA Vue 3, dépôt frère `../jeux-front` sur la machine du propriétaire). **Le contrat entre les deux vit ici** (OpenAPI pour le REST, JSON Schema pour le WebSocket) ; le front en fige une copie à un commit précis.
- **Hébergement** : même hébergeur (DigitalOcean) et même domaine (`kantin.eu`) qu'un autre projet du propriétaire, sans rapport avec celui-ci. Aucun nouveau nom de domaine : `soiree-jeux.kantin.eu` est un sous-domaine. **Tu ne connais pas cet autre projet, tu ne le modifies pas et tu ne lis pas ses dossiers** : ce qu'il faut savoir de lui pour cohabiter est dans [ADR 0009](docs/adr/0009-deploiement-et-hebergement-partage.md) et le skill `/jeux-ops`.
- **Langue** : le produit est en français, au tutoiement. **Le code est en français sans accent** (classes, méthodes, colonnes, routes, codes d'erreur, commentaires, tests), **sauf les termes techniques** (`Repository`, `Loader`, `Command`, `Handler`, `Query`, `Controller`, `Bus`, `DTO`, `Clock`, `UuidGenerator`, noms de bibliothèques) : ADR 0002 point 8, décision du propriétaire du 2026-12-19. Les ADR, la documentation, les messages de commit et de PR sont en français (avec accents).

## Source de vérité

- **Décisions d'architecture** : `docs/adr/README.md` (index). À lire avant de développer. En cas de désaccord avec ce fichier, l'ADR gagne. Les ADR marqués `Proposed` sont des propositions de la préparation du terrain : le premier agent les fait valider (ou amender) par le propriétaire avant de s'appuyer dessus.
- **Feuille de route et tickets** : `docs/roadmap.md` (ordre d'exécution), `docs/tickets/JB-xxx-*.md`. Le front a la sienne (`JF-xxx`).
- **Questions au propriétaire** : `docs/questions-ouvertes.md`. Une décision a un défaut raisonnable : applique-le, note-le, ne demande que ce qui est bloquant.
- **Protocole temps réel** : `docs/realtime/protocole.md` (le contrat WebSocket, propriété du back).
- **Skills** (dans `.claude/skills/`) :
  - `/jeux-demarrage` : la première session, pas à pas ; à lire en premier tant que le squelette n'existe pas.
  - `/jeux-dev` : écrire du code selon l'architecture (lecture, écriture, endpoint, Definition of Done).
  - `/jeux-temps-reel` : le serveur WebSocket (protocole, sécurité, processus long, tests).
  - `/jeux-nouveau-jeu` : ajouter un jeu (moteur de règles pur, vue privée, tests).
  - `/jeux-ops` : release, déploiement, retour arrière, sauvegarde, hébergement partagé.
  - `/jeux-po` : garder le flux et les textes simples pour des proches non techniques.
- Changer une convention = mettre à jour l'ADR, ce fichier, le skill concerné et la feuille de route **dans le même commit**.

## Décisions du propriétaire (ne se rouvrent pas sans lui)

PHP pour le back, Vue pour le front, **WebSocket** pour le temps réel, deux dépôts distincts, sous-domaine `soiree-jeux.kantin.eu`, pas de nouveau nom de domaine, même hébergeur que son autre projet. Tout le reste est à décider selon les ADR.

Décidé le 2026-12-19 : **pas de compte**, joueurs et salles **temporaires** (une salle vit moins de 8 h) ; chaque joueur reçoit un **uuid v7** du serveur que le front garde dans le `localStorage` et qui lui fait retrouver sa place (ADR 0007) ; **PostgreSQL**, pas Redis ; vocabulaire **« salle »** ; **code en français sans accent** (ADR 0002 point 8) ; API **BFF** dont le contrat OpenAPI (généré par nelmio, commité dans `docs/api/openapi.json`) est partagé avec le front.

## Pile technique et environnement (ADR 0010, proposée)

- **Symfony** (dernière mineure stable de la branche 8 à la date d'initialisation, vérifiée à la source, `symfony/*` sur une seule mineure) + PHP stable récent, PostgreSQL, Doctrine, Messenger (deux bus), Security (authentificateur par uuid `Bearer`, ADR 0007 : pas de JWT, pas de cookie), Rate Limiter, Lock. Pas de Twig, pas de Mailer, pas de session serveur.
- **Tout tourne dans Docker, rien sur l'hôte** : la machine du propriétaire (Windows + WSL 2 + Docker Desktop) n'a **ni `php`, ni `composer`, ni `python3`**. Passer par `make` (`make help`) ; `make sh` ouvre un shell dans le conteneur.
- Services de développement : `php` (API), `realtime` (WebSocket, même image, mémoire plafonnée), `database` (PostgreSQL). Premier jeu : « Dessine des mots » (`docs/jeux/dessine-des-mots.md`, ADR 0012). Le temps réel est en pur PHP (`amphp/websocket-server` 4, spike JB-002, `docs/realtime/spike-resultats.md`) sur la même image que l'API.
- **Ports hauts propres au projet**, jamais 80, 443, 8080, 8443 (déjà pris sur la machine) ; ne jamais arrêter un conteneur qui n'est pas de ce projet.
- Dépannage (Docker arrêté, fichiers `root`, processus long, `git stash -u`) : `.claude/skills/jeux-dev/references/environnement-dev.md`.

## Architecture (hexagonale, DDD, CQRS)

Le code est organisé en **contextes métier** sous `src/`. Contextes (ADR 0002) : `Identite` (joueurs temporaires, uuid), `Salle` (salles, codes d'invitation, présence), `Jeu` (parties, moteur de règles, un module par jeu), `Shared` (briques transverses : bus, modèle de base, horloge, générateur d'identifiants, aléa). Chaque contexte a trois couches :

```
src/{Context}/
  Domain/          # cœur métier, zéro dépendance framework / infrastructure
    Model/         # agrégats, entités, objets-valeurs (PHP pur)
    Interface/     # ports (interfaces de repository et de services)
    Service/       # services de domaine (logique multi-agrégats)
    Event/         # événements de domaine
    Exception/     # exceptions métier
  Application/     # orchestration des cas d'usage
    Command/{UseCase}/{UseCase}Command.php + {UseCase}Handler.php
    Query/{UseCase}/{UseCase}Query.php + {UseCase}QueryHandler.php + {X}DTO.php
    Loader/        # ports de lecture : interfaces {X}Loader (rendent des DTO)
  Infrastructure/  # adaptateurs concrets (framework, base, HTTP, WebSocket)
    Entity/        # entités Doctrine (séparées du Domain\Model)
    Repository/    # {X}PostgreSQLRepository (écriture, agrégats)
    Loader/        # {X}PostgreSQLLoader (lecture, DTO)
    Http/Api/{UseCase}/  # {UseCase}ApiController JSON `/api/v1`
    Realtime/      # adaptateur WebSocket entrant : message → commande ou requête
    EventListener/ # écoute les événements de domaine
```

**Règle de dépendance** : `Domain` ne dépend de rien (ni Application, ni Infrastructure, ni Symfony, ni Doctrine). `Application` dépend du `Domain` seul (par ses interfaces). `Infrastructure` dépend des deux et les implémente, jamais l'inverse. **Un contexte n'importe jamais un autre contexte** : il lui parle par un port à lui (`Application/Port/`) adapté dans `Infrastructure/Acl/`, qui appelle un service d'application publié par le producteur ; `Shared` ne contient aucune notion métier d'un contexte. Les événements de domaine servent aux effets sans retour.

### CQRS

- **Écritures** : `CommandBusInterface::dispatch()` envoie une `{UseCase}Command` (DTO `readonly`, sans logique) à son `{UseCase}Handler` (`#[AsMessageHandler]`, Symfony Messenger). Le bus de commandes est **transactionnel** : une commande est atomique.
- **Lectures** : `QueryBusInterface::ask()` envoie une `{UseCase}Query` (`final readonly`) à son `{UseCase}QueryHandler` (`#[AsMessageHandler(bus: 'query.bus')]`), qui délègue à un port `Loader` et renvoie un `{X}DTO` (`final readonly`).
- **Règles fermes** : un `QueryHandler` n'appelle jamais un `Repository` ; un `CommandHandler` n'appelle jamais un `Loader` ; un `QueryHandler` ne modifie pas l'état (une lecture qui crée si absent = une commande puis une requête) ; un controller ou un adaptateur WebSocket n'injecte que les **interfaces** des deux bus, jamais un repository, un loader ni un modèle de domaine.
- Le Repository sert à **charger pour modifier** un agrégat ; pour **afficher**, un Loader (DTO, SQL direct, jointures sur identifiants, calculs d'affichage précalculés).

### Modèle de domaine

- Classes `final`, propriétés `private`, jamais d'ORM dedans. `creer(...)` pour une nouvelle instance (règles de création), `charger(array)` réservé à l'infrastructure et aux builders de test, mutations par méthodes métier.
- Identifiants et dates **injectés** (`UuidGenerator`, `Clock`) ; l'**aléa aussi** (`RandomSource`) : jamais `new \DateTimeImmutable()`, `Uuid::v4()`, `random_int()` ou `shuffle()` dans le Domain. C'est ce qui rend une partie rejouable et testable.
- Un agrégat référence les autres **par identifiant**, jamais par l'objet. Un modèle est une copie : un cas d'usage charge un agrégat une seule fois et le passe.
- Une exception par agrégat (`{Agregat}Exception extends DomainException`) avec des méthodes statiques nommées par cas (`introuvable()`, `pleine()`, `pseudoDejaPris()`), pas de `new XException("...")` dispersé.

## API JSON (`/api/v1`)

- Controllers dans `Infrastructure/Http/Api/{UseCase}/`, suffixe `ApiController`, un controller = une route = une action, `#[Route]` sur `__invoke()`. Documentation OpenAPI (`#[OA\…]`) obligatoire ; le contrat complet est commité (`docs/api/openapi.json`, `make openapi`, `make openapi-check` en CI).
- Lecture : le DTO de la query ; liste = `{member, totalItems}`. Écriture : `204`, ou `201` + `Location`. Erreurs : `{error:{message}}` où le message est **un code stable en majuscules** **en français** (`SALLE_PLEINE`, `PAS_TON_TOUR`) que le front traduit : on reformule le texte côté front, jamais le code. `404` introuvable, `409` conflit d'état, `422` règle non respectée, `403` réservé à l'autorisation, `429` plafond de débit (avec `Retry-After`).
- Stateless, **BFF** : une écriture peut rendre la ressource obtenue pour épargner un appel au front (ADR 0006). Le joueur vient de l'uuid v7 de `Authorization: Bearer` (`#[CurrentUser]`, ADR 0007), **jamais du corps** ; cet uuid est un secret : jamais dans une réponse destinée à un autre joueur, une adresse, un journal. Un niveau d'accès par route (voter propriétaire) : « connecté » n'est pas une autorisation. Entrées validées (`#[MapRequestPayload]`, `Assert\…`, `422`) ; nombres bornés dans le corps ET dans le modèle de domaine.

## Temps réel

Le serveur WebSocket est **un second point d'entrée** de la même application (même image, même code, autre commande de démarrage), pas un second back. Un message reçu devient une commande ou une requête sur les mêmes bus ; **le serveur fait autorité** : le client propose une action, le domaine décide. Détail et sécurité : ADR 0003 et 0005, skill `/jeux-temps-reel`. Jamais de logique de jeu dans l'adaptateur WebSocket.

## Tests

- Un **handler** (commande ou requête) se teste en **unitaire**, jamais avec la base ni le noyau : doubles en mémoire `{X}InMemoryRepository` / `{X}InMemoryLoader` (le loader en mémoire est un double idiot : il rend les DTO programmés et enregistre ses appels), `FrozenClock`, `ControlledUuidGenerator`, `SeededRandomSource`, `SpyEventDispatcher`. Pas de `createMock()` sur les interfaces du projet.
- La **persistance** (mapping, SQL, jointures) se teste seulement dans `tests/*/OutputAdapter/`, sur la vraie base, chaque test dans une transaction annulée ; un test **crée ses propres données** (builders), aucune fixture globale.
- Les **règles d'un jeu** se testent en pur (états, actions, vues privées), sans framework (skill `/jeux-nouveau-jeu`).
- Controllers et adaptateurs WebSocket : doubles de bus, on vérifie la commande construite, le statut et les clés JSON ; quelques tests de bout en bout avec un vrai client WebSocket, pas plus.
- Structure `// Given` / `// When` / `// Then`. Sortie propre : un test n'écrit jamais sur la sortie, un avertissement fait échouer. Couverture avec seuil **en cliquet** (il ne baisse jamais). Détail : ADR 0008.

## Garde-fous qualité

`make quality` agrège l'analyse statique (PHPStan, niveau relevé au fil du temps, la baseline ne fait que diminuer), les règles d'architecture (Deptrac : couches, contextes étanches, pas de repository dans un `QueryHandler`, pas de loader dans un `CommandHandler`, pas de base dans un test de handler) et la validation du contrat OpenAPI. `make test` avant chaque commit ; `make audit` (`composer audit`) quand `composer.*` change. Tout tourne dans Docker : passer par `make`.

## Dépendances

Dependabot hebdomadaire (correctifs et mineures groupés), montées **majeures** à la main, une PR par chantier. Une PR de dépendances ne se fusionne que verte, sans notice ni dépréciation : on corrige, on ne masque pas. `symfony/*` reste contraint à une seule mineure.

## Déploiement

Une **release GitHub** (tag `vX.Y.Z` sur `main`) construit l'image, la publie sur GHCR (étiquette = version exacte, jamais `latest`) et la déploie. Le serveur ne construit jamais rien. Une migration reste **compatible avec la version précédente du code** (le retour arrière remet le code, pas le schéma). Secrets : jamais dans git, dans une image ni dans le chat. **L'approbation du déploiement est au propriétaire.** Skill `/jeux-ops`, ADR 0009.

## Git et livraison

- Un commit par unité logique, message court **en français** (`feat:`, `fix:`, `docs:`, `chore:`, `refacto:`), **sans `Co-Authored-By`**. Jamais de push ni de merge local sur `main` (**tout passe par une pull request**, décision du propriétaire du 2026-12-20), de force-push (si une branche de PR est en conflit : fusionner `origin/main` dans la branche, ou en ouvrir une nouvelle), de `--no-verify`, de commit rouge ; `git status` relu avant tout `git add`.
- Branche par ticket depuis `main`, une PR par ticket, description suivant `.github/pull_request_template.md` (Quoi / Vérifié / À relire), sans pied d'attribution. **Le propriétaire a autorisé l'assistant à fusionner les PR (2026-12-20, les deux dépôts)** : en **squash** (`gh pr merge --squash --delete-branch`, un commit par ticket sur `main`), seulement si **tous** les contrôles de la CI sont verts et la PR relue par toi-même, jamais en enchaînant le merge derrière un `gh pr checks` dans un pipe. Le jeton de l'assistant ne peut pas régler la protection de `main` : à faire par le propriétaire (Settings → Branches : PR obligatoire, contrôles de CI obligatoires, squash seul).
- Le propriétaire **n'est pas devops** : une seule étape par message, le but en une phrase, ce qu'il doit voir si ça marche, puis tu attends son résultat. Tout terme technique nouveau est défini.
