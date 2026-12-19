# JB-003 — Squelette : Symfony, Docker de dev, `make`, qualité, CI

**Type** : mise en place (le premier code du dépôt). **Effort conseillé** : élevé (les garde-fous posés ici durent).

## Contexte

Rien n'existe. Ce ticket pose le socle **sans aucune logique métier** : tout ce qui rend les tickets suivants sûrs.

## À faire

1. Pile et environnement : **ADR 0010** (à valider d'abord avec le propriétaire). Dernière mineure stable de Symfony 8 et de PHP à la date du jour (vérifiée à la source, pas de mémoire), contrainte `symfony/*` sur une seule mineure.
2. Docker de développement (services `php`, `realtime`, `database`, un `Dockerfile` à étages, UID de l'hôte, ADR 0010) : tout tourne dans Docker (ni `php` ni `composer` sur l'hôte), `make install`, `make start`, `make stop`, `make sh`, `make help` ; ports hauts propres au projet, jamais 80, 443, 8080, 8443 (les noter dans le `README`), et démarrage vérifié quand ces ports sont occupés.
3. Base PostgreSQL en conteneur, migrations Doctrine, base de test jetable, `DatabaseTestCase` (schéma créé une fois, transaction annulée par test).
4. Arborescence des contextes (ADR 0002) **vide** mais déjà soumise à Deptrac.
5. Garde-fous (ADR 0008) : PHPStan au niveau le plus haut possible **sans baseline**, Deptrac (couches, contextes, interdits listés), PHPUnit avec seuil de couverture en cliquet, règle « tout controller et tout handler de requête a un test », `composer audit`, `make quality`, `make test`, `make test-fast`.
6. CI GitHub Actions : tests, qualité, audit. Dependabot hebdomadaire. Modèle de PR (Quoi / Vérifié / À relire). `.gitignore` relu.
7. `README.md` : comment démarrer en cinq commandes, où lire la suite.

## Critères d'acceptation

- `make install && make test && make quality` passe sur une machine neuve, y compris en CI.
- Un test factice par couche prouve que les garde-fous **échouent** quand on viole la règle (un repository injecté dans un `QueryHandler` fait rougir Deptrac).
- Aucune logique métier dans le dépôt.
