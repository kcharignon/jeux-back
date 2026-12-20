# Dessine des mots — règles et décisions

**Statut** : spécification du premier jeu (2026-12-20, demande du propriétaire). Source de vérité des **règles** pour le back et le front. Décisions : [ADR 0012](../adr/0012-premier-jeu-dessine-des-mots.md). Mécanique commune des jeux : ADR 0004, skill `/jeux-nouveau-jeu`.

## En une phrase

Chacun son tour, un joueur reçoit trois mots, en choisit un et le **dessine en 30 secondes** ; les autres devinent. **Plus on devine vite, plus on gagne de points ; plus le dessinateur fait deviner de monde et vite, plus il en gagne** : tout le monde a intérêt à deviner vite ou à se faire deviner.

## Joueurs et déroulé

- 2 à 8 joueurs (les membres de la salle au moment du lancement). L'**hôte** de la salle lance la partie (`POST /api/v1/salles/{code}/parties`, un seul jeu au catalogue pour l'instant). Qui arrive après le lancement **regarde** (spectateur) jusqu'à la fin de la partie.
- Une partie = autant de **manches** que de joueurs : chacun dessine **une fois**, dans l'ordre d'arrivée dans la salle. Le classement final additionne les points des manches.
- Une manche a trois phases, chronométrées **par le serveur** (échéance dans l'état ; jamais le client) :

| Phase | Durée | Ce qui se passe |
|---|---|---|
| `choix` | 15 s | Le dessinateur voit 3 mots et en choisit un. Sans choix à temps : le **premier** est pris d'office (son poids n'augmente pas). |
| `dessin` | **30 s** | Le dessinateur dessine ; les autres voient le dessin en direct, connaissent le **nombre de lettres** et proposent des mots. |
| `revelation` | 6 s | Le mot est montré à tous, avec les points de la manche, puis la manche suivante commence (ou le classement final s'affiche). |

- La phase `dessin` s'arrête **avant** les 30 s si tous les devineurs ont trouvé, ou si le dessinateur quitte la salle (les points déjà gagnés restent acquis).
- Un joueur qui quitte la salle sort de la partie ; moins de 2 joueurs restants : la partie s'arrête sur le classement du moment. Un joueur déconnecté mais encore dans la salle reste dans la partie (il peut revenir et reprendre : ADR 0005).

## Les mots

- Fichier `data/dessine-des-mots/mots.json` : **20 000 mots communs de la langue française**, tableau d'objets `{"mot": "jet-ski", "poids": 1}`. Lettres minuscules **accentuées** et **traits d'union** autorisés (`jet-ski`, `arc-en-ciel`) ; pas de nom propre, de sigle, d'espace, d'apostrophe ni de mot grossier. Sources et licences dans `data/dessine-des-mots/LISEZMOI.md`.
- **Poids** : chaque mot commence à **1**. Quand un dessinateur **choisit** un mot parmi les trois, son poids augmente de 1. Les mots courants, que l'on choisit souvent, sont donc proposés de plus en plus ; les mots rares ou désuets, qu'on laisse de côté, restent à 1 et sortent peu.
- **Tirage** : trois mots **distincts**, tirés **au hasard proportionnellement à leur poids** (sans remise), avec la `RandomSource` injectée (rejouable en test).
- **Où vivent les poids** : le fichier JSON (poids de départ) est dans l'image, donc en lecture seule en production ; les augmentations sont comptées en base (`mot_choix`) et le poids effectif est `poids du fichier + nombre de choix`. La commande `app:mots:exporter` réécrit le JSON avec les poids courants pour les versionner. 

## Deviner

- Le devineur voit un **indice de forme** : un `_` par lettre et le trait d'union à sa place (`___-____` pour `jet-ski`), jamais les lettres.
- Une proposition est comparée **sans casse, sans accents et sans traits d'union ni espaces** (`Jet Ski`, `jetski` et `jet-ski` sont acceptés ; le pluriel ne l'est pas). `œ` vaut `oe`, `æ` vaut `ae`.
- **On ne voit pas les tentatives des autres.** On voit les siennes, avec le retour « pas ça » ou « trouvé ! ». Tout le monde voit **qui a déjà trouvé** (dans l'ordre), sans le mot.
- Un joueur qui a trouvé ne peut plus proposer. Le dessinateur et les spectateurs ne proposent pas (`PAS_DEVINEUR`).

## Points (barème dans une seule classe `Bareme`, valeurs de départ)

Soit `T = 30 000 ms` et `t` le temps écoulé depuis le début de la phase `dessin` quand le devineur trouve.

- **Devineur** : `20 + ⌊80 × (T − t) / T⌋` points (100 s'il trouve tout de suite, 20 au dernier moment, calcul entier). Pas de points s'il ne trouve pas.
- **Dessinateur** : `⌊(somme des points de tous les devineurs) / 2⌋` : monte avec le **nombre** de devineurs et avec leur **rapidité**. 0 si personne ne trouve.
- Exemple à 4 joueurs : trois devineurs trouvent à 3 s, 12 s et 27 s → 92, 68 et 28 points ; le dessinateur gagne `⌊(92+68+28)/2⌋ = 94`.

## Le dessin

- Une **grille logique de 320 × 240 cases**, fond blanc, **16 couleurs** numérotées (0 à 15, palette ci-dessous). Le serveur ne dessine jamais : il **valide, ordonne et relaie** des actions ; chaque client **rejoue** la même liste d'actions avec la **même rastérisation** (propriété du front, ticket JF-014, avec des vecteurs d'essai) pour que le seau de peinture donne le même résultat partout.
- Outils : **crayon** (couleur, épaisseur), **formes** (Carré, Triangle rectangle isocèle, Rond ; contour ou plein), **pot de peinture** (remplit la zone de même couleur, 4 voisins), **annuler** la dernière action. 4 épaisseurs (indices 0 à 3 : 2, 4, 8, 16 cases).
- Palette (indice : nom) : 0 blanc (fond ; sert de gomme), 1 noir, 2 gris clair, 3 gris foncé, 4 rouge, 5 orange, 6 jaune, 7 vert clair, 8 vert foncé, 9 turquoise, 10 bleu clair, 11 bleu foncé, 12 violet, 13 rose, 14 marron, 15 beige. Les teintes exactes sont au front.
- Formes : un glissement va de `(x0, y0)` à `(x1, y1)`. Le côté `c = max(|x1−x0|, |y1−y0|)` ; la case englobante part de `(x0, y0)` dans le sens du glissement. **Carré** : la case englobante. **Rond** : le disque inscrit. **Triangle rectangle isocèle** : angle droit en `(x0, y0)`, jambes de longueur `c` le long des deux côtés de la case ; le sens du glissement choisit l'une des quatre orientations.
- Actions (champ `op`) : `trait` (`id`, `couleur`, `epaisseur`, `points` [[x,y]…], `fin`) envoyé **par morceaux** pendant le geste (≤ 12 messages par seconde), `forme` (`forme`, `x0`, `y0`, `x1`, `y1`, `couleur`, `epaisseur`, `plein`), `remplir` (`x`, `y`, `couleur`), `annuler`.
- **Bornes serveur** (refus `ACTION_ILLEGALE`, rien ne change) : coordonnées entières dans la grille, couleur 0 à 15, épaisseur 0 à 3, aucun champ en trop ni en moins ; au plus 500 points par morceau, **500 points par trait** (les morceaux d'un trait partagent son `id`, un trait terminé par `fin: true` ne reprend pas), **4 000 points** et **400 actions** par manche ; seul le dessinateur, seulement en phase `dessin`. Un `id` de trait est un entier ou un texte de 24 caractères au plus.
- **Devinettes** : 60 caractères au plus par essai, 100 essais par manche et par joueur, plus d'essai une fois le mot trouvé. Le dessinateur (ou qui a quitté la partie) qui propose reçoit `PAS_DEVINEUR` (403) ; hors phase `dessin`, `ACTION_ILLEGALE`.
- **Départ en cours de partie** (action système `joueur_parti`, JB-017 la déclenche quand on quitte la salle) : le dessinateur qui part fait passer à la révélation (ses points déjà gagnés restent) ou, pendant le choix, à la manche suivante ; un joueur parti est sauté dans l'ordre ; à moins de deux joueurs, la partie s'arrête sur le classement du moment.

## Ce que chacun voit (vues privées)

| | Dessinateur | Devineur | Spectateur |
|---|---|---|---|
| Mot | oui (celui qu'il a choisi, dès `dessin`) | **non**, jamais avant `revelation` | non |
| Les 3 propositions | oui (`choix`) | non | non |
| Indice de forme, minuteur, scores | oui | oui | oui |
| Dessin en direct | oui | oui | oui |
| Qui a trouvé | oui | oui | oui |
| Ses propres tentatives | — | oui | — |
| Tentatives des autres | non | non | non |

Aucun événement ni instantané ne contient le mot avant `revelation` (un test de contrat le prouve).

## Hors périmètre

Indices progressifs (lettres révélées), choix de la durée ou du nombre de manches, salons de mots par thème, chat, relancer une partie sans quitter la salle (le front propose « Rejouer » : nouveau `POST …/parties`), dessin des spectateurs.
