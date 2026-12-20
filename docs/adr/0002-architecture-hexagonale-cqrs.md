# 0002 — Architecture hexagonale, DDD, CQRS, contextes étanches

- **Statut** : Proposed
- **Date** : 2026-12-19
- **Liens** : `CLAUDE.md` (« Architecture »), skill `/jeux-dev`, [0004](0004-moteur-de-regles-et-journal-d-actions.md), [0008](0008-tests-et-garde-fous.md)

## Contexte

Le propriétaire a un autre projet PHP qui suit une architecture hexagonale avec DDD et CQRS, qu'il maîtrise et qui a tenu dans la durée. Il veut les mêmes bonnes pratiques ici. Un jeu en temps réel ajoute une contrainte : la logique de jeu doit être pure et rejouable pour être testée et pour qu'une partie survive à un redémarrage.

## Décision

1. **Trois couches par contexte** : `Domain` (aucune dépendance), `Application` (dépend du Domain par ses interfaces), `Infrastructure` (implémente). Un contexte n'importe jamais un autre contexte ; il lui parle par un port à lui adapté dans `Infrastructure/Acl/`.
2. **Contextes de départ** : `Identite`, `Salle`, `Jeu`, `Shared`. Un contexte de plus se justifie par un ADR. `Shared` ne contient que des briques techniques (bus, base des modèles, `Clock`, `UuidGenerator`, `RandomSource`, exceptions de base) et jamais un type métier d'un contexte.
3. **CQRS** : écriture par `CommandBusInterface::dispatch()` (bus transactionnel), lecture par `QueryBusInterface::ask()` (bus séparé). Un handler = un cas d'usage = un fichier. Un `QueryHandler` n'appelle pas de Repository, un `CommandHandler` n'appelle pas de Loader, une lecture ne modifie rien.
4. **Repository pour charger et modifier un agrégat, Loader pour afficher** (DTO `final readonly`, calculs d'affichage précalculés, jamais un modèle de domaine en sortie).
5. **Modèle riche** : `creer()` / `charger()`, propriétés privées, identifiants, dates **et aléa** injectés, exceptions par agrégat avec méthodes statiques nommées. Un agrégat référence les autres par identifiant.
6. **Concurrence** : une partie est modifiée une action à la fois (verrou d'agrégat ou version vérifiée à l'enregistrement, ADR 0004) ; une entité modifiable par plusieurs requêtes porte une `version` (`ETag` / `If-Match` facultatif, `412` si périmée).
7. Les événements de domaine servent aux effets sans retour (diffusion aux joueurs, statistiques) ; le consommateur réagit par une commande à lui.
8. **Langue du code** (décision du propriétaire, 2026-12-19) : tout ce qui est **métier** est en **français sans accent** (classes, méthodes, propriétés, tables et colonnes, routes, codes d'erreur, commentaires, messages de test) : `Joueur`, `Salle`, `Pseudo`, `CodeSalle`, `Salle::creer()`, `rejoindre()`, `SALLE_PLEINE`. Reste en anglais tout **terme technique** (patron, framework, bibliothèque) : `Repository`, `Loader`, `Command`, `Handler`, `Query`, `Controller`, `Bus`, `DTO`, `Port`, `Acl`, `Clock`, `UuidGenerator`, `RandomSource`, `Doctrine`, `Messenger`, les suffixes `ApiController`, `PostgreSQLRepository`. Les noms de contextes suivent : `Identite`, `Salle`, `Jeu` ; `Shared` (brique technique) reste. La documentation (ADR, tickets, guide) garde ses accents.

## Conséquences

- Positives : la logique de jeu se teste sans framework ni base ; le REST et le WebSocket partagent les mêmes cas d'usage ; les règles sont vérifiables par des outils.
- Négatives : plus de fichiers qu'un CRUD ; un jeu simple paie le même squelette (assumé, le projet est pensé pour durer).
- Garde-fou : Deptrac (couches, contextes, pas de repository dans un `QueryHandler`, pas de loader dans un `CommandHandler`, pas de base dans les tests de handlers), PHPStan, `QueryConventionTest` (attribut du bus de lecture, un handler par requête).

## Alternatives écartées

- Symfony « à plat » (controllers + Doctrine) → la logique de jeu se mélangerait au transport ; testabilité et rejeu perdus.
- Event sourcing complet → coût et complexité sans besoin avéré ; un **journal d'actions** (ADR 0004) donne le rejeu sans y passer.
