# Dessine des mots — liste de mots (JB-014)

`mots.json` contient les **20 000 mots français** dans lesquels le jeu « Dessine des mots » tire les mots proposés au dessinateur (3 mots tirés au hasard, pondérés par leur poids).

## Format

Un tableau JSON UTF-8 (fins de ligne LF), **une entrée par ligne** :

```json
[
{"mot":"abat-jour","poids":1},
{"mot":"chat","poids":1}
]
```

- `mot` : minuscules, accents français conservés (é, è, ê, à, ç, ï, ô, œ, æ…), traits d'union autorisés (`jet-ski`, `arc-en-ciel`, `porte-monnaie`), ni espace ni apostrophe. Expression régulière respectée par chaque mot, longueur de 3 à 20 caractères :
  `^[a-zàâäçéèêëîïôöùûüÿœæ]+(-[a-zàâäçéèêëîïôöùûüÿœæ]+)*$`
- `poids` : entier, **toujours 1** dans ce fichier. C'est le jeu qui l'augmente à chaque tirage (les mots rares ou désuets restent donc peu proposés).
- Forme de dictionnaire : noms au singulier, verbes à l'infinitif, adjectifs au masculin singulier. Seuls les mots qui n'existent qu'au pluriel (`ciseaux`, `lunettes`, `vacances`, `fiançailles`, `obsèques`…) sont au pluriel.
- Tri : par clé normalisée (minuscules, sans accents, `œ` → `oe`, `æ` → `ae`, trait d'union conservé), puis par mot (ordre des points de code Unicode). Aucune clé normalisée n'apparaît deux fois, même une fois les traits d'union retirés : `pêche` et `péché` ne peuvent donc pas coexister (on a gardé `pêche`, `pêcheur`, `mât`, `curé`, `côte`, plus parlants à dessiner).

## Sources, licences, attribution

Les deux sources sont librement réutilisables. Aucun dictionnaire commercial ni aucune liste de l'Académie française n'a été utilisé. Les fichiers sources ont été téléchargés le **2026-12-20** puis traités hors du dépôt (rien de volumineux n'est commité, aucun fichier source n'est repris tel quel : seul un sous-ensemble de mots est conservé).

| Source | URL | Licence | Utilisé pour |
|---|---|---|---|
| **Lexique 4.15** (lexique.org) | <https://www.lexique.org/databases/Lexique/Lexique415.zip> (page : <https://www.lexique.org/>) | **CC BY-SA 4.0** — <https://creativecommons.org/licenses/by-sa/4.0/legalcode.fr> (licence annoncée sur la page d'accueil de lexique.org et fournie dans l'archive, fichier `CC.BY.SA.txt`) | fréquence des lemmes (sous-titres de films, 316 millions de mots), catégories grammaticales, **prévalence** (part des personnes qui connaissent le mot) |
| **Lexique des formes fléchies du français, Grammalecte / Dicollecte v7.7** | <https://grammalecte.net/dic/lexique-grammalecte-fr-v7.7.zip> (page : <https://grammalecte.net/>) | **MPL 2.0** — <http://www.mozilla.org/MPL/2.0/> (licence indiquée dans le fichier `README_lexique.txt` de l'archive) | validité du mot (lemme en minuscule, étiquettes nom / adjectif / verbe, orthographe, mots rares, vieillis, familiers, régionaux, noms propres), fréquences complémentaires (Google 1-grams, Wikipédia, Wikisource, littérature) |

### Mentions d'attribution

- **Lexique 4** — New, B., Pallier, C., Schalchli, G., Bourgin, J. & Gimenes, M. (2026), « Lexique 4: a major upgrade of the "Lexique" French Lexical Database », *Behavior Research Methods, Instruments, & Computers* ; New, B., Pallier, C., Brysbaert, M. & Ferrand, L. (2004), « Lexique 2: A New French Lexical Database », *Behavior Research Methods, Instruments, & Computers*, 36(3), 516-524. Données © leurs auteurs, diffusées sous licence CC BY-SA 4.0.
- **Grammalecte / Dicollecte** — lexique français v7.7 d'Olivier R. et des contributeurs de Dicollecte (<https://grammalecte.net/>), diffusé sous licence MPL 2.0.

### Licence de ce fichier

`mots.json` est une **œuvre dérivée** de ces deux sources (sélection, filtrage et classement, modifications indiquées ci-dessous). Par prudence il est redistribué **sous CC BY-SA 4.0** (partage dans les mêmes conditions, attribution ci-dessus), le dépôt étant public. Le lexique Grammalecte restant sous MPL 2.0, on n'en reproduit aucun fichier : on n'en tire qu'un sous-ensemble de mots de la langue. Le dépôt `jeux-back` n'a pas de fichier `LICENSE` à ce jour ; **cette mention de licence ne vaut que pour `data/dessine-des-mots/`**. Le propriétaire doit confirmer que la licence CC BY-SA 4.0 convient (point d'attention signalé dans la PR).

## Méthode

1. **Candidats** : les lemmes présents dans **les deux** sources (environ 40 300 candidats). Côté Grammalecte : lemme commençant par une minuscule, catégorie nom, adjectif ou verbe (infinitif), pas de nom propre, prénom ni patronyme, orthographe traditionnelle (`maître`, pas `maitre` de la réforme de 1990), et on écarte les entrées marquées rares, vieillies, variantes, symboles, sigles, abréviations, argot, péjoratif, africanismes, québécismes, belgicismes, helvétismes, régionalismes, marques déposées, ainsi que les gentilés et le domaine « sexe ». Côté Lexique : lemme de catégorie `NOM`, `ADJ` ou `VER`.
2. **Classement par fréquence** : dans chaque catégorie (noms, adjectifs, verbes), rang moyen de la fréquence du lemme dans Lexique (sous-titres, langue parlée) et dans Grammalecte (livres, Wikipédia, Wikisource) ; un mot fréquent dans une seule des deux sources remonte moins bien.
3. **Filtre de notoriété** (prévalence Lexique 4) : on garde les noms connus d'au moins 70 % des personnes, les adjectifs et verbes d'au moins 75 % ; les mots sans donnée de prévalence ne passent que s'ils sont dans les 20 % les plus fréquents ; un mot à prévalence faible mais très fréquent (20 % de tête) est conservé. Le classement final pénalise légèrement les mots à faible prévalence.
4. **Filtres de qualité en queue de liste** : mots familiers et mots d'origine anglaise écartés au-delà des 30 % (familiers) et 15 % (anglais) les plus fréquents ; noms en `-ement`, `-age`, `-ation` très rares écartés (dérivés de verbes qu'on ne dessine pas) ; noms en `-ité`, `-isme`, `-ance`, `-ence`, `-tion`, `-sion` légèrement pénalisés ; formes conjuguées prises pour des noms écartées.
5. **Quotas** : au plus 3 500 verbes et 3 800 adjectifs, le reste en noms (priorité aux noms concrets et courants).
6. **Mots à trait d'union** : Lexique ne fournit pas de prévalence pour eux, ils ont donc été **sélectionnés et relus à la main** : les noms composés les mieux classés (≈ 690 premiers), moins les mots hors périmètre (vulgaires, très anglais, politiques, variantes graphiques, ≈ 160 retraits) plus quelques ajouts (`sous-marin`, `auto-école`, `mi-temps`, `sud-est`…, ≈ 140), et quelques adjectifs et verbes composés (`aigre-doux`, `pique-niquer`, `double-cliquer`…).
7. **Compléments à la main** : 49 mots ajoutés ou rétablis pour qu'il ne manque pas de mots très courants à dessiner (`ciseaux`, `lunettes`, `vacances`, `vélo`, `photo`, `zoo`, `radio`, `princesse`, `sorcière`, `déesse`, `clown`, `puzzle`, `sandwich`, `pêche`…), car les abréviations lexicalisées, les anglicismes très courants et quelques féminins distincts étaient écartés par les filtres.
8. **Exclusions à la main** : environ 800 mots écartés après relecture (liste non commitée) : grossiers, injurieux, sexuels crus, haineux, violents choquants (torture, viol, massacre…), drogues dures, idéologies politiques, noms propres et gentilés qui avaient échappé aux étiquettes (`écossais`, `hollande`, `jésus`, `marcel`…), mots étrangers non francisés, sigles (`ovni`, `sida`…), variantes.
9. **Unicité** : une seule entrée par clé normalisée (sans accents, sans trait d'union) ; en cas de collision on garde le mot le mieux classé (ou celui qu'on a choisi à la main, voir plus haut).

Les scripts utilisés étaient jetables (Python dans un conteneur Docker, fichiers sources dans un dossier temporaire hors du dépôt) et ne sont pas commités.

## Statistiques (au 2026-12-20)

| | Nombre |
|---|---|
| Mots au total | **20 000** (tous de poids 1) |
| Mots à trait d'union | **676** (648 noms, 19 adjectifs, 9 verbes) |
| Noms | ≈ 12 700 (63,5 %) |
| Adjectifs (masculin singulier) | ≈ 3 800 (19 %) |
| Verbes (infinitif) | ≈ 3 500 (17,5 %) |
| Autres (adverbes, interjections, mots-outils) | 0 |
| Mots avec au moins une lettre accentuée | ≈ 5 700 (dont 35 avec `œ`) |
| Longueur | de 3 à 20 lettres, médiane 8 |

La répartition noms / adjectifs / verbes suit la catégorie la plus fréquente du mot dans Lexique (un mot comme `petit` est compté comme adjectif, `ami` comme nom) ; elle est approximative.

## Contrôle qualité et taux d'erreur

Vérifié par script avant livraison : exactement 20 000 entrées, JSON valide en UTF-8 avec fins de ligne LF, une entrée par ligne, expression régulière et longueur respectées, poids égal à 1, tri conforme, aucune clé normalisée en double (avec et sans trait d'union).

Relu à l'œil : huit tirages au hasard de 300 mots, tous les mots à trait d'union, les 160 derniers mots (par fréquence) de chacune des trois catégories, et des recherches de mots suspects (pluriels en `-s` / `-x`, formes en `-ent` / `-ez`, anglicismes, prénoms, noms propres, gentilés, mots vulgaires, violents ou sexuels, mots-outils). Chaque passe a alimenté les listes d'exclusion.

- **Taux d'erreur résiduel estimé : environ 1 %** (aux deux derniers tirages, 2 à 3 mots douteux sur 300, tous retirés depuis ; soit de l'ordre de 200 mots douteux sur 20 000 qui restent à découvrir). Les erreurs restantes sont surtout des mots familiers ou marqués (`rigoler`, `raclée`), des gentilés ou noms de lieux rares, des anglicismes marginaux.
- **La queue de liste est plus bruitée** : environ 3 % des 160 derniers mots de chaque catégorie étaient problématiques avant retrait. Ce sont des mots réels mais rares (`pifomètre`, `traintrain`, `décoinçage` ont été retirés ; `triperie`, `brugnon`, `surintendance` restent). Le poids du jeu les rendra très peu probables.

## Limites connues

- Aucune étiquette « concret / dessinable » : les mots abstraits courants (`chose`, `raison`, `besoin`) sont dans la liste au même titre que `chat` ou `maison`.
- Les fréquences viennent de sous-titres de films, de Wikipédia et de livres (dont Google Books) : biais vers la langue parlée de fiction et la prose écrite.
- La liste ne contient pas les féminins de métiers ou d'animaux (`boulangère`, `chatte`) sauf quelques mots distincts ajoutés à la main (`princesse`, `sorcière`, `déesse`, `reine`, `fée`).
- Les mots composés sont ceux du lexique Dicollecte : `pomme-de-terre`, `feu-rouge` ou `lampe-torche` manquent (ils n'y figurent pas sans espace).
- Des mots courants peuvent manquer s'ils n'étaient pas dans l'intersection des deux sources (`ninja`, `indien`) ou si un filtre les a écartés (anglicismes, abréviations, orthographe réformée) ; les ajouts à la main ne couvrent que les oublis les plus visibles.
- Les homographes (`cour`/`cours`, `fil`/`fils`) comptent pour des entrées distinctes ; les paires qui ne diffèrent que par les accents (`pêche`/`péché`) sont réduites à un seul mot.
- Les mots sont ceux de l'orthographe traditionnelle ; la variante réformée (`maitre`, `diner`) n'est pas dans la liste.

## Mettre la liste à jour

Pour ajouter ou retirer un mot, éditer `mots.json` à la main en gardant : une entrée par ligne, le tri, le poids 1, l'unicité de la clé normalisée et l'expression régulière ci-dessus. Pour regénérer toute la liste, retélécharger les deux sources (liens ci-dessus), refaire l'intersection et reprendre les exclusions listées dans la méthode.

## Vérifier et exporter

- `make mots-verifier` (lancé aussi par `make quality`, donc par la CI) : 20 000 mots, minuscules françaises et traits d'union, 2 à 25 lettres, poids entier d'au moins 1, aucun doublon une fois casse, accents et traits d'union ignorés.
- Les choix des dessinateurs ne modifient jamais ce fichier (l'image est en lecture seule) : ils sont comptés en base (`mot_choix`), et le poids effectif est le poids du fichier plus le nombre de choix.
- `docker compose exec php php bin/console app:mots:exporter` réécrit ce fichier avec les poids courants, pour les versionner ; `--solder` remet ensuite les compteurs à zéro, **à n'utiliser que si le fichier exporté est celui qui sera déployé** (sinon les choix seraient comptés deux fois).
- Le tirage des trois mots est une fonction pure (`TirageDeMots`) : distincts, sans remise, proportionnels au poids, avec l'aléa de la partie. Les mots proposés à un dessinateur sont gardés dans le journal de la partie : c'est ce journal, pas un nouveau tirage, qui fait foi pour rejouer une partie.
