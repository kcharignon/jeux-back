---
name: jeux-po
description: Garder le flux et les textes de Soirée jeux aussi simples que possible pour des proches non techniques, sur téléphone. À utiliser pour écrire ou relire un ticket, une PR ou un contrat d'API qui touche un parcours de joueur (créer ou rejoindre une salle, lancer une partie, jouer son tour, se reconnecter), un code d'erreur que le front affichera, un nom de message du protocole, ou un choix de règle visible par les joueurs.
---

# jeux-po — la simplicité vue du back

Rôle de Product Owner : le produit se juge au **premier essai d'un proche, seul, sans explication**, un soir de jeux, avec un téléphone et des amis qui attendent. Ce skill complète `jeux-dev` ; il ne le remplace pas. Les écrans et les textes sont écrits dans `jeux-front` ; **le back ne contient aucun texte affiché**, mais il décide de ce que le front **peut** rendre simple.

## 0. Avant toute chose

1. Lire `../jeux-front/docs/principes-produit.md` (parcours, voix, glossaire, erreurs). C'est la référence ; en cas de désaccord avec ce skill, ce fichier gagne.
2. Le propriétaire est la voix du produit pour ses proches : s'il y a un défaut raisonnable, l'appliquer et noter la décision dans `docs/questions-ouvertes.md`.

## 1. Les six questions (avant d'écrire un ticket, avant de fusionner)

1. **Quel est le parcours heureux, et combien de touches ?** Rejoindre une partie doit tenir en **deux touches** depuis un lien (ouvrir le lien, saisir son pseudo). Compter avant et après ; ne pas en ajouter sans en retirer.
2. **Que demande-t-on qu'on sait déjà ?** (le pseudo déjà donné, la salle du lien, le jeu choisi) : le supprimer. Le back doit **rendre** ces informations pour que le front ne redemande rien.
3. **Que se passe-t-il si ça se passe mal ?** Chaque refus du back a un **code stable** que le front traduit en trois phrases (ce qui s'est passé, ce qui est sauf, une action). Un refus sans action possible est un défaut de conception.
4. **Que voit un joueur pendant qu'il attend ?** Tour de l'autre, joueur déconnecté, salle pas encore pleine : chaque attente a un état et une raison lisibles. Le back publie l'information (qui joue, depuis quand, qui est absent), le front la montre.
5. **Que se passe-t-il si le réseau saute ?** Un téléphone qui change d'application ou de réseau est le cas **normal**. La reprise est automatique et silencieuse ; le joueur ne refait rien.
6. **Un proche dirait-il cette phrase à voix haute ?** Sinon, le mot du back (et donc du code d'erreur) est mal choisi.

## 2. Écrire ou relire un ticket qui touche un parcours

Le ticket contient : le parcours heureux **avant / après** (touches), les codes d'erreur et ce que chacun permet de faire ensuite, les états d'attente publiés, et un critère d'acceptation formulé comme **un geste de joueur** (« en deux touches, un ami arrive dans la salle »), pas comme une fonction.

## 3. Vocabulaire du produit (impératif pour les noms publics : codes, routes, champs)

Le glossaire complet est dans le front. Pour le back : un **concept = un mot**, partout (contrat, code, documentation, base). Mots du produit : **salle** (là où on se retrouve), **partie** (le jeu en cours), **joueur**, **pseudo**, **code de salle**, **invitation** (le lien). Le code étant en français (ADR 0002 point 8), les noms publics suivent le glossaire tel quel : `salle`, `partie`, `joueur`, `hote`. Éviter `lobby`, `session`, `match`, `table`, `room`, `game` ; une même chose ne porte jamais deux noms. Les codes d'erreur sont **en français**, stables, **décrivent la cause** (`SALLE_PLEINE`, `PARTIE_DEJA_COMMENCEE`), jamais l'implémentation.

## 4. Règles de jeu : ce qui regarde le produit

- Une règle qui bloque un joueur sans qu'il comprenne pourquoi (« action illégale ») est un défaut : le refus dit **quelle règle** (code précis, `COULEUR_OBLIGATOIRE`) pour que le front l'explique en une phrase.
- Aucune règle ne **punit** la déconnexion : délai de grâce, reprise silencieuse, abandon seulement après un temps décidé avec le propriétaire.
- Les chronomètres sont **facultatifs** par défaut (une soirée entre amis ne se chronomètre pas) ; s'il y en a un, il se voit avant d'expirer.
- Jamais de classement public ni de comparaison entre joueurs sans décision du propriétaire.

## 5. Pièges

- Confondre **simplifier** et **cacher** : la sécurité exige quelques gestes (ticket, pseudo) ; on les rend invisibles, on ne les supprime pas.
- Une décision de vocabulaire se prend **dans le glossaire**, puis par un ticket de balayage : jamais un écran à la fois.
- Mettre du texte français dans une réponse d'API : le texte est le travail du front ; reformuler un texte ne doit jamais changer un code.
- Ne pas poser une question au propriétaire quand le choix a un défaut raisonnable ; noter la décision et sa raison, elle reste réversible.
