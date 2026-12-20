---
name: jeux-nouveau-jeu
description: Ajouter ou modifier un jeu de société dans `jeux-back` : moteur de règles pur et déterministe (`ReglesDuJeu`), état, actions, événements, aléa injecté, vue privée par joueur, fin de partie et classement, chronomètres, tests de règles et test de contrat commun. À utiliser pour le jeu traceur (morpion), tout nouveau jeu, une variante de règle, ou un bogue de règle signalé par un joueur.
---

# jeux-nouveau-jeu — un jeu = un module de règles pures

Décision : ADR 0004. Un jeu n'ajoute **aucun** code de transport, de persistance ou de sécurité : il implémente le port `ReglesDuJeu` (il suffit que la classe l'implémente : `services.yaml` l'étiquette `app.jeu.regles` et le catalogue la trouve) ; son test hérite de `tests/Jeu/Domain/ContratDeReglesTestCase.php`. Si tu as besoin de toucher le serveur WebSocket pour ton jeu, c'est que le port manque quelque chose : écris d'abord un ADR.

## 0. Avant de commencer

1. Lire ADR 0004 et `docs/realtime/protocole.md` (le message `game.action` porte l'intention, validé par un schéma **du jeu**).
2. Obtenir du propriétaire **les règles exactes** (livret, variante maison, nombre de joueurs, durée d'un tour) ; ne pas les reconstituer de mémoire : une règle de jeu mal comprise est un bogue qu'on ne voit qu'en jouant. Noter les règles retenues dans `docs/jeux/{nom}.md` (ce que fait le jeu, ce qu'il ne fait pas, les cas limites décidés).
3. Décider ce qui est **public** et ce qui est **privé** à un joueur, par écrit, avant le code.

## 1. Ce que le module contient (`src/Game/Domain/Games/{Nom}/`)

| Élément | Rôle |
|---|---|
| Définition | identifiant stable du jeu, nom, nombre de joueurs min et max, options (avec bornes) |
| État | objet-valeur immuable ou agrégat privé du jeu ; **jamais sérialisé tel quel vers un client** |
| Actions | une classe par intention (jouer une carte, poser un pion) ; construites depuis un message **déjà validé** par son schéma |
| Événements | ce qui s'est passé (carte jouée, pli remporté), avec leur **visibilité** : public, ou privé à tel joueur |
| Règles | état initial (joueurs, options, `RandomSource`), actions légales d'un joueur, application d'une action, vue pour un joueur, fin de partie, classement |
| Schéma | JSON Schema de l'action, dans `docs/realtime/schemas/games/{nom}/` |

## 2. Règles de conception

- **Pur et déterministe** : même état + même action + même graine = même résultat. Aucune horloge, aucun identifiant généré, aucun `random_int`, `shuffle` ou `rand` : l'aléa passe par `RandomSource`. Un mélange est une fonction de la source injectée.
- **Le joueur qui agit vient de la connexion**, jamais du message. L'action ne porte pas « qui je suis ».
- **Toute action est vérifiée** par le domaine : bon joueur, bonne phase, action légale. Une action illégale lève une exception de domaine à code stable (`PAS_TON_TOUR`, `ACTION_ILLEGALE`) et **ne change rien**.
- **Aucune information cachée dans un événement public.** Un tirage de carte est un événement privé pour le joueur qui pioche et un événement public (« X pioche une carte ») pour les autres.
- **Chronomètre** : une échéance est une donnée d'état (instant calculé avec l'horloge **fournie**) ; l'expiration est une action système appliquée par le serveur quand l'échéance passe, jamais décidée par un client.
- **Fin de partie** : classement et raison (victoire, abandon, temps) sont des données du domaine ; un abandon est une règle du jeu (qui gagne si un joueur part ?), décidée avec le propriétaire.
- Les noms du domaine sont en anglais ; les libellés affichés (« Carte jouée ») ne sont **pas** dans le back : le front traduit des codes.

## 3. Tests (ADR 0008, sans framework)

1. **Scénarios de règles** : suite d'actions → état ou événements attendus, y compris la fin de partie et chaque cas limite écrit dans `docs/jeux/{nom}.md`.
2. **Actions illégales** : chaque refus possible, avec la preuve que l'état n'a pas bougé.
3. **Test de contrat commun à tous les jeux** (le même pour chaque jeu, branché sur le catalogue) :
   - rejouer une partie depuis sa graine et son journal redonne exactement le même état ;
   - pour chaque joueur, la vue ne contient rien de ce qui est privé à un autre (comparer la vue sérialisée à une liste de valeurs interdites) ;
   - une action rejouée avec le même `id` n'a pas d'effet de plus (côté application) ;
   - les bornes de joueurs sont respectées.
4. **Aléa** : tester avec une source à graine fixe ; ajouter un test statistique minimal (toutes les cartes présentes une seule fois après un mélange).
5. **Propriété** (si utile) : pour un état quelconque atteignable, `actions légales` ⊆ ce que `appliquer` accepte, et appliquer une action légale ne casse jamais un invariant (nombre de cartes, scores).

## 4. Brancher le jeu

1. Déclarer le jeu au catalogue (un seul endroit) ; `GET /api/v1/games` le liste (identifiant, nom, bornes de joueurs, options).
2. Ajouter schéma d'action et exemples ; régénérer le contrat ; relire le diff.
3. Prévenir le front par le contrat : **le back publie, le front fige**. Le front écrit le plateau et les textes (`jeux-front`, skill `jeux-front-dev`, § « Nouveau jeu »).
4. Mettre à jour la feuille de route et `docs/jeux/{nom}.md`.

## 5. Pièges

- Envoyer l'état complet « pour simplifier » : c'est la triche. Toujours `viewFor`.
- Un état qui contient la graine ou le paquet restant dans une vue : à tester explicitement.
- Mélanger deux fois avec une source partagée dans un ordre non déterministe (un `foreach` sur un ensemble non ordonné) : rejeu cassé. Trier avant d'itérer.
- Calculer une échéance avec l'heure du client.
- Un jeu qui dépend d'un autre contexte : il n'en connaît aucun, il reçoit les joueurs sous forme d'identifiants et d'options.
