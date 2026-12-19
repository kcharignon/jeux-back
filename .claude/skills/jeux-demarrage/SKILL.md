---
name: jeux-demarrage
description: Première session sur `jeux-back` (aucun code n'existe encore) : par où commencer, quoi lire, quoi valider avec le propriétaire, dans quel ordre poser le squelette, les erreurs à ne pas faire. À utiliser dès que le dépôt n'a pas de `src/` ou que la feuille de route n'a aucun ticket coché, pour reprendre la main après le terrain préparé, ou pour savoir « où en est-on, que faire ensuite ».
---

# jeux-demarrage — reprendre le projet depuis zéro

Le dépôt a été **préparé sans code** (2026-12-19) : décisions proposées, feuille de route, skills. Ton premier travail n'est pas de coder : c'est de **faire valider le cap** par le propriétaire, puis de poser un socle qui rend les tickets suivants sûrs.

## 0. Lire, dans cet ordre (≈ 20 minutes)

1. `CLAUDE.md` (le guide), puis `docs/adr/README.md` et les ADR 0001 à 0010.
2. `docs/roadmap.md` (ordre des tickets), `docs/questions-ouvertes.md` (ce qui est décidé, ce qui ne l'est pas), `docs/realtime/protocole.md` (le contrat WebSocket, brouillon).
3. Les skills : `/jeux-dev` (comment écrire le code), `/jeux-temps-reel`, `/jeux-nouveau-jeu`, `/jeux-ops`, `/jeux-po`.
4. Le dépôt frère `../jeux-front` (`CLAUDE.md`, `docs/roadmap.md`) pour savoir ce que le front attend du contrat. **Tu ne le modifies pas** depuis ce dépôt.

Tu **ne connais pas** l'autre projet hébergé sur le même serveur et tu n'y touches pas : tout ce qu'il faut en savoir est dans l'ADR 0009.

## 1. Ce qui est décidé par le propriétaire (ne se rouvre pas)

PHP pour le back, Vue pour le front, WebSocket, deux dépôts, `soiree-jeux.kantin.eu`, pas de nouveau nom de domaine, même hébergeur que son autre projet. Produit : jeux de société en ligne, en temps réel, entre proches non techniques.

## 2. Ordre de travail

1. **JB-001 (cadrage)** : en séance, avec lui. Valider les ADR un par un, trancher Q1, Q7, Q11, demander la règle de fusion (Q12). Pas de code avant.
2. **JB-002 (spike WebSocket)** et **JB-003 (squelette)** : indépendants, mais JB-002 donne les chiffres de mémoire dont dépend l'hébergement.
3. Puis `Shared` (JB-004), `Identity` (JB-005), `Lobby` (JB-006), serveur temps réel (JB-007), premier jeu traceur (JB-008), reprise (JB-009).
4. Le déploiement (JB-010) peut commencer dès que le squelette existe : plus tôt on déploie un « bonjour » de bout en bout, moins on découvre d'ennuis d'hébergement à la fin.

Un ticket = une branche = une PR. À chaque fin de ticket : cocher la feuille de route dans la même PR.

## 3. Comment parler au propriétaire

- Il **n'est pas devops** et le français est sa langue : une étape par message, le but en une phrase, ce qu'il doit voir si ça marche, puis tu attends son résultat. Tu définis chaque terme technique nouveau. Jamais de liste d'étapes à la suite.
- **Jamais de secret dans le chat** (mot de passe, clé, jeton) : il les saisit lui-même sur le serveur ; tu fournis les commandes qui les génèrent là-bas.
- Une décision a un défaut raisonnable : applique-le, écris la décision et sa raison dans `docs/questions-ouvertes.md`, ne demande que ce qui est bloquant.
- Si tu butes sur un point de l'hébergement, dis honnêtement ce que tu sais et ne sais pas (par exemple la mémoire réelle du serveur : on la mesure, on ne la suppose pas).

## 4. Pièges

- Coder avant JB-001 : les ADR sont des propositions ; certains choix (hébergement, bibliothèque WebSocket, invités ou comptes) peuvent changer la forme du code.
- Mettre de la logique de jeu dans le serveur WebSocket ou dans un controller. Elle vit dans le domaine du jeu (ADR 0004).
- Installer PHP ou Node sur l'hôte : tout tourne dans Docker (`make`).
- Brancher quoi que ce soit sur le serveur du propriétaire sans qu'il l'ait demandé : tu ne te connectes à aucun serveur de production, tu prépares des scripts qu'il lance lui-même (`! commande` dans la session).
- Écrire un type de message WebSocket « à la volée » : le contrat d'abord (`docs/realtime/`), le code ensuite.
- Faire grossir un ticket : noter le reste sous « Hors périmètre » de la feuille de route.
- Fusionner une PR sans l'accord explicite du propriétaire pour ce dépôt (tant que Q12 n'est pas tranchée), ou avec une CI qui n'est pas entièrement verte.

## 5. Définition de « le terrain est posé »

`make install && make test && make quality` passent en local et en CI ; les ADR 0002 à 0010 ne sont plus `Proposed` sans raison ; un « bonjour » (route `/api/v1/health`) est déployable. Là, passe aux tickets métier.
