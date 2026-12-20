# JB-006 — `Salle` : créer, rejoindre par code ou lien, retrouver sa place, quitter

**Type** : fonctionnalité. **Dépend de** : JB-005 (`Identite`). **Décision** : ADR 0007 (points 3, 4, 8, 9). Le front en fige une copie du contrat : `jeux-front/docs/tickets/JF-005-salle-creer-rejoindre-quitter.md`. **Contrat** : `docs/api/openapi.json` fait foi.

## Parcours (geste de joueur)

Un proche reçoit un lien `…/salle/K7M2QX`, l'ouvre, tape son pseudo : il est dans la salle avec les autres. Son téléphone s'éteint, il rouvre le lien : il retrouve **sa place et son pseudo d'origine**. Un autre joueur a déjà « Léa » : il tape « Léa2 » et entre, sans repartir de zéro.

## À faire

1. **Domaine** (`src/Salle/Domain/`) : agrégat `Salle` (`SalleId` uuid v7, `CodeSalle`, `creeLe`, `expireLe` = création + 8 h, `capacite` 8, membres). `Membre` (`JoueurId`, `Pseudo` **copié** à l'arrivée, `rejointLe`, `estHote`). `CodeSalle` : 6 caractères parmi `ABCDEFGHJKMNPQRSTUVWXYZ23456789`, insensible à la casse, normalisé en majuscules, tiré par `RandomSource` (jamais `random_int`). Comportements : `Salle::creer()` (le créateur est hôte), `rejoindre(JoueurId, Pseudo)` **idempotent** (déjà membre : rien ne change, pseudo d'origine gardé ; sinon `SalleException::pleine()` ou `::pseudoDejaPris()` selon `Pseudo::cle()`), `quitter(JoueurId)` (l'hôte part : le membre arrivé le plus tôt devient hôte ; salle vide = à supprimer), `estExpiree()`. Un joueur n'est que dans **une** salle (invariant de la base : `joueur_id` unique dans `membre_salle`).
2. **Application** : `CreerSalleCommand` (joueur, pseudo facultatif résolu par le controller = corps ou pseudo du joueur courant), `RejoindreSalleCommand` (code, joueur, pseudo), `QuitterSalleCommand` (code, joueur). Handlers : charger la salle visée, la modifier, **puis** quitter l'ancienne salle du joueur, enregistrer les deux dans la même transaction du bus (si la salle visée refuse, rien ne bouge) ; repousser le joueur au moins jusqu'à `expireLe` de la salle par le port `ProlongationJoueur` (`Application/Port/`), adapté dans `Infrastructure/Acl/` vers `ProlongerJoueurJusquaCommand` d'`Identite` (vérifier le comportement d'un `dispatch` imbriqué dans le bus transactionnel : `DispatchAfterCurrentBusMiddleware` ou équivalent, test à l'appui). Quitter est **idempotent** : toujours `204`. Requêtes : `LireSalleQuery` (code + joueur courant → `SalleDTO {code, capacite, expireLe, joueurs[{pseudo, estHote, estMoi}]}` ; `introuvable` ou expirée = `404 SALLE_INTROUVABLE`, non-membre = `403 PAS_DANS_LA_SALLE`) et `LireSalleCouranteQuery` (joueur → `SalleDTO|null`, publiée pour `Identite`).
3. **Infrastructure** : tables `salle (id uuid pk, code char(6) unique, cree_le, expire_le, capacite)` et `membre_salle (salle_id fk on delete cascade, joueur_id uuid unique, pseudo, cle_pseudo, rejoint_le, est_hote)` avec **unicité `(salle_id, cle_pseudo)`** (migration compatible avec la version précédente) ; `SallePostgreSQLRepository` (ignore les salles expirées, verrou ou version pour deux arrivées simultanées dans la dernière place), `SallePostgreSQLLoader` (filtre sur `expire_le`, ordre d'arrivée, **aucun identifiant de joueur dans le DTO**). Collision de code : réessai dans le handler (le controller ne connaît pas le code, il pose `LireSalleCouranteQuery` après la commande). Commande console `app:purger-expires` (supprime salles et joueurs expirés ; sa planification est JB-012 ; l'exactitude des lectures n'en dépend pas).
4. **HTTP** : `CreerSalleApiController` (`POST /api/v1/salles`, `201` + `Location` + `SalleDTO`), `LireSalleApiController`, `RejoindreSalleApiController` (`200` + `SalleDTO`, corps facultatif `{pseudo}`), `QuitterSalleApiController` (`204`). Un code mal formé est traité comme introuvable (`404`), sans message différent. Limiteurs : lecture de salle 60 par minute par joueur, essais de code inconnu 30 par 10 minutes par adresse, création de salle plafonnée par joueur. `#[OA\…]` identiques au contrat.
5. **`GET /api/v1/moi`** : brancher l'adaptateur `SalleCouranteLoader` d'`Identite` sur `LireSalleCouranteQuery` (`salleCourante` complète, `null` si expirée).
6. **Documentation** : coche JB-006 dans `docs/roadmap.md`, régénère le contrat, vérifie l'absence d'écart avec le brouillon.

## Tests

- Domaine pur : code (alphabet, casse, tirage avec `SeededRandomSource`), capacité, `PSEUDO_DEJA_PRIS` (`Léa` contre `lea`), idempotence de `rejoindre`, transfert de l'hôte, salle vide, expiration.
- Handlers en unitaire (`SalleInMemoryRepository`, `FrozenClock`) : quitter l'ancienne salle en rejoignant la nouvelle, **rien ne change si la nouvelle refuse**, prolongation du joueur demandée.
- Persistance en `tests/Salle/OutputAdapter/` : unicités (joueur, pseudo dans la salle, code), cascade, filtre sur l'expiration, deux arrivées simultanées pour la dernière place.
- Controllers : statuts et clés JSON (`201`, `200`, `204`, `401`, `403`, `404`, `409`, `422`, `429`) ; l'uuid d'aucun joueur ne figure dans une réponse ; `estMoi` vrai pour le seul demandeur.
- Bout en bout : A crée, B rejoint par le code, B « rafraîchit » (`rejoindre` avec un autre pseudo : l'ancien est gardé), A quitte (B devient hôte), B quitte (la salle disparaît), avancer l'horloge de 8 h (`404`).

## Critères d'acceptation (gestes de joueur)

- Un joueur crée une salle et obtient un code et la liste (lui seul, hôte). Un deuxième ouvre le lien, tape son pseudo : les deux se voient.
- Un joueur qui rouvre le lien de sa propre salle y retrouve sa place et son pseudo d'origine, même s'il tape un autre pseudo.
- La 9e personne reçoit `SALLE_PLEINE` ; un pseudo déjà pris (casse et accents ignorés) reçoit `PSEUDO_DEJA_PRIS` et peut réessayer avec un autre sans repartir de zéro.
- Une salle de plus de 8 h n'existe plus pour personne, et `GET /moi` ne la montre plus.
- `make quality` et `make test` verts, `make openapi-check` vert sans écart.

## Réalisé (2026-12-20)

Fait comme décrit ; les points qui ne se déduisent pas du code :

- **Contrat** : `make openapi-check` est **complet** (`OPENAPI_MODE ?= --complet` dans le Makefile) : les 7 opérations sont codées et identiques. Seul écart avec le brouillon : `PseudoFacultatifCorps.pseudo` est `nullable: true, default: null` (nelmio l'émet pour un champ facultatif ; `{}` et `{"pseudo": null}` valent « pas de pseudo »). Le front re-copie le contrat.
- **Concurrence** : `trouverParCode` et `trouverCourante` font `SELECT … FOR UPDATE` sur la ligne de la salle, dans la transaction du bus : deux arrivées pour la dernière place se suivent, la seconde voit la salle pleine. La base garde le filet (un joueur dans une seule salle = clé de `membre_salle`, un pseudo par salle, un seul hôte par salle). **Pas encore de test à deux processus** (DAMA tient une seule connexion) : à faire avec les tests de processus longs (JB-007/JB-012). Deux joueurs qui échangent de salle au même instant peuvent s'interbloquer : PostgreSQL en annule un (500, le front réessaie) ; improbable à 8 amis, noté.
- **Un joueur dans une seule salle** : le service de domaine `QuitterLaSalleCourante` quitte l'ancienne AVANT d'enregistrer la nouvelle, mais APRÈS que le domaine a accepté (salle pleine, pseudo pris : rien ne bouge, testé). L'ancienne salle expirée non purgée se quitte aussi (`trouverCourante` ne filtre pas l'expiration).
- **Prolongation du joueur** : port `ProlongationJoueur` adapté par `ProlongationJoueurAcl` vers `ProlongerJoueurJusquaCommand`. Le `dispatch` imbriqué dans le bus transactionnel fonctionne (une seule transaction, test de bout en bout : un joueur dans une salle de 23 h 59 reste connu jusqu'à elle).
- **Code de salle** : tiré par `RandomSource` (31 caractères, 6 positions), réessai jusqu'à 10 fois si une ligne (même expirée) a ce code ; un code mal formé est traité comme inconnu partout (404 en lecture, `204` en quittant). La lecture passe le code brut au Loader, qui le normalise (le `QueryHandler` n'importe pas de modèle de domaine).
- **Plafonds** : `creation_salle` 10 par 10 minutes par joueur ; `code_inconnu` 30 par 10 minutes par adresse, compté par `RejoindreSalleApiController` **seulement sur `SALLE_INTROUVABLE`** (un retour sur sa propre salle ne compte jamais) ; la lecture de salle suit le plafond commun de 60 par minute et par joueur.
- **Anti-corruption** : `Identite/Infrastructure/Acl/SalleCouranteAcl` (port de lecture d'`Identite`) et `Salle/Infrastructure/Acl/ProlongationJoueurAcl` ; Deptrac autorise une classe d'`Infrastructure/Acl` à implémenter un `Loader` de son contexte. Les VO `JoueurId` et `Pseudo` de `Salle` sont des copies (un contexte n'en importe pas un autre).
- **Purge** : `app:purger-expires` appelle chaque `PurgeurExpires` (tag `app.purgeur`) : `SallesExpireesPurgeur`, `JoueursExpiresPurgeur`. Les lectures ne dépendent pas d'elle ; sa planification est JB-012 (pense aussi à `cache:pool:prune` pour les compteurs de débit).
- Le seuil de couverture passe à 99,81 %.

## Hors périmètre

Choix du jeu, démarrage de partie, présence en direct, joueurs fantômes (Q17), exclusion par l'hôte. (Le changement de pseudo en place est fait : JB-013.)
