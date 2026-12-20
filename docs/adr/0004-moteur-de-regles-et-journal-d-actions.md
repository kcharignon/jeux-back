# 0004 — Moteur de règles pur et déterministe, journal d'actions, vue privée

- **Statut** : Proposed
- **Date** : 2026-12-19
- **Liens** : [0002](0002-architecture-hexagonale-cqrs.md), [0003](0003-temps-reel-serveur-autoritaire.md), skill `/jeux-nouveau-jeu`

## Contexte

Le produit portera plusieurs jeux de société, certains avec de l'information cachée (main de cartes, tuiles) et de l'aléa (mélange, dés). Il faut ajouter un jeu sans toucher au reste, prouver ses règles par des tests, rejouer une partie après une panne ou pour comprendre une réclamation (« j'ai été volé »), et ne jamais envoyer à un joueur ce qu'il n'a pas le droit de voir.

## Décision

1. **Un jeu est un module du contexte `Jeu`** (`src/Jeu/Domain/Jeux/{NomDuJeu}/`) qui implémente le port `ReglesDuJeu` (livré par JB-008 : état JSON-compatible, `Partie`, `Action`, `Transition`, échéances dans l'état, actions système `temps_ecoule`, test de contrat commun `ContratDeReglesTestCase`). Le port décrit, en termes de domaine : l'identité du jeu et ses bornes de joueurs, la création de l'état initial (joueurs, options, source d'aléa), les actions légales d'un joueur, l'application d'une action (rend les événements produits), la vue de l'état pour un joueur donné, la fin de partie et le classement.
2. **Les règles sont pures et déterministes** : aucune horloge, aucun identifiant, aucun aléa autre que la `RandomSource` injectée, aucune base, aucun framework. Même état + même action + même graine = même résultat.
3. **Journal d'actions** : une partie stocke sa graine (jamais envoyée à un client avant la fin de la partie, voire jamais) et la liste ordonnée des actions acceptées, chacune avec un numéro de séquence croissant sans trou. Un snapshot périodique de l'état accélère la reprise ; il est reconstructible depuis le journal. Une partie se **rejoue** donc exactement.
4. **Une action à la fois par partie** : le numéro de séquence attendu est vérifié à l'écriture (verrou de l'agrégat ou version), deux actions simultanées ne s'appliquent jamais ensemble ; la seconde reçoit un refus clair et le client resynchronise.
5. **Vue privée obligatoire** : tout ce qui part vers un client passe par `viewFor(état, joueur)`. L'état complet ne sort jamais du serveur. Un événement diffusé est calculé **par destinataire** (public, ou privé à un joueur). Un test par jeu prouve qu'un joueur ne reçoit rien de caché des autres.
6. **L'aléa est côté serveur**, par une source cryptographiquement sûre en production (`random_int`) injectée sous l'interface `RandomSource` ; les tests utilisent une source à graine fixe.
7. **Chronomètres** : un délai de tour est une donnée de la partie (échéance), vérifiée par le serveur ; ce n'est jamais le client qui dit « le temps est écoulé ».
8. **Jeu traceur** : le premier jeu livré est volontairement trivial (morpion) pour valider toute la chaîne ; le deuxième a de l'information cachée pour valider la vue privée.

## Conséquences

- Positives : ajouter un jeu ne touche ni le transport ni la persistance ; rejeu et reprise gratuits ; triche côté client impossible par construction.
- Négatives : discipline stricte sur la pureté ; un journal à stocker et à purger.
- Garde-fou : tests de règles sans framework ; règle Deptrac « `Jeu\Domain` ne dépend de rien » ; test de contrat commun à tous les jeux (rejeu identique, vue privée, actions illégales refusées) ; PHPStan interdit `random_int`, `shuffle`, `rand`, `new \DateTimeImmutable` dans `Jeu\Domain`.

## Alternatives écartées

- Règles dans les handlers → non testables en pur, mélangées au transport.
- Event sourcing intégral, état recalculé à chaque lecture → complexité sans besoin ; journal + snapshot suffisent.
- Laisser le client calculer sa vue à partir de l'état complet → expose les cartes cachées.
