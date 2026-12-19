# 0008 — Pyramide de tests et garde-fous qualité

- **Statut** : Proposed
- **Date** : 2026-12-19
- **Liens** : [0002](0002-architecture-hexagonale-cqrs.md), [0004](0004-moteur-de-regles-et-journal-d-actions.md), skill `/jeux-dev`

## Contexte

Un projet de jeu en temps réel casse de façon discrète : une règle de jeu oubliée, un message mal numéroté, une fuite de mémoire dans un processus long. Seule une discipline de tests et des règles vérifiées par des outils tiennent dans la durée.

## Décision

1. **Chaque couche est testée une fois, isolée de ses voisines.** Un handler (commande ou requête) est testé en **unitaire** : aucun noyau, aucune base, aucune classe d'`Infrastructure`, des doubles en mémoire qui implémentent les mêmes interfaces que la production. La persistance se teste **uniquement** dans `tests/*/OutputAdapter/`, sur la vraie base, jamais par transitivité à travers un handler.
2. **Doubles** : `{X}InMemoryRepository` (double fonctionnel : il stocke et retrouve) ; `{X}InMemoryLoader` (double idiot : il rend des DTO programmés et enregistre ses appels, il ne rejoue ni filtre ni tri) ; `FrozenClock`, `ControlledUuidGenerator`, `SeededRandomSource`, `SpyEventDispatcher`. Pas de `createMock()` sur les interfaces du projet. Builders de test (`tests/Helper/Builder/`).
3. **Tests de base** : le schéma est créé une fois, chaque test tourne dans une transaction annulée, **crée ses propres données** et n'asserte que sur elles. Aucune fixture globale (les fixtures ne servent qu'au développement).
4. **Règles de jeu** : tests purs, sans framework, par scénario (suite d'actions → état attendu), plus un **test de contrat commun à tous les jeux** (une partie rejouée depuis son journal redonne le même état ; une action illégale est refusée sans changer l'état ; la vue d'un joueur ne contient rien de caché).
5. **Temps réel** : l'adaptateur WebSocket se teste avec des doubles de bus (message → commande construite, accusé, erreur, schéma refusé). **Quelques** tests de bout en bout avec un vrai client sur un serveur éphémère : connexion avec ticket, tour de jeu entre deux clients, reprise après coupure, plafonds. Les bornes de temps utilisent de fausses minuteries, jamais `sleep` réel.
6. **Contrats** : chaque message du protocole émis par le back est validé contre son JSON Schema en test ; `make openapi-check` pour le REST.
7. **Budget SQL des écritures** (en cliquet) : un test mesure le nombre de requêtes de chaque cas d'usage d'écriture ; un cas plus gourmand fait échouer la suite, un cas allégé impose de réécrire le budget.
8. **Outils** : PHPStan (niveau de départ à fixer par le premier agent, **le plus haut possible dès le départ** puisqu'il n'y a pas d'existant ; aucune baseline au départ), Deptrac (couches, contextes étanches, interdits ci-dessus, aucun builder dans `src/`), règle qui exige un test pour tout handler de requête et tout controller, couverture avec seuil en cliquet, `composer audit` en CI.
9. **Exécution** : `make test` (série, référence) et `make test-fast` (parallèle, une base par processus) ; la CI joue la suite avec couverture. Un test qui n'échoue qu'en parallèle est un défaut du test (état partagé), à corriger et non à masquer.
10. **Sortie propre** : un test n'écrit jamais sur la sortie ; un avertissement ou une dépréciation fait échouer ; le journal du conteneur est un `NullLogger` en test.
11. **Mutation de test** : avant de retirer ou d'alléger un test, lire les deux, vérifier par mutation à la main que le test restant échoue encore.

## Conséquences

- Positives : couche la plus testée = la plus rapide ; un test rouge localise la couche en cause ; les règles d'architecture ne dépendent pas de la mémoire de quelqu'un.
- Négatives : un double en mémoire par port ; les tests de bout en bout sont plus lents et sont donc peu nombreux.
- Garde-fou : Deptrac pour l'isolation des tests de handlers ; seuil de couverture en CI.

## Alternatives écartées

- Tester les handlers avec la vraie base → lent, fragile, brouille l'origine d'un échec.
- Beaucoup de tests de bout en bout WebSocket → lents et instables ; la logique se prouve plus bas dans la pyramide.
