# 0012 — Premier jeu : « Dessine des mots », mots pondérés, dessin rejoué par les clients

- **Statut** : Accepted (2026-12-20, demande du propriétaire)
- **Date** : 2026-12-20
- **Liens** : [règles du jeu](../jeux/dessine-des-mots.md), [0003](0003-temps-reel-serveur-autoritaire.md), [0004](0004-moteur-de-regles-et-journal-d-actions.md), [0005](0005-protocole-temps-reel-et-contrat.md), [0011](0011-evenements-de-salle-entre-api-et-temps-reel.md)

## Contexte

Le propriétaire veut comme **premier jeu** un jeu de dessin à deviner. L'ADR 0004 prévoyait un morpion comme jeu traceur ; ce jeu-ci est plus riche : temps réel, chronomètres, dessin en direct, information cachée (le mot), points selon la rapidité. Il faut une liste de 20 000 mots français, qui s'adapte à l'usage.

## Décision

1. **Le premier jeu livré est « Dessine des mots »** (identifiant `dessine-des-mots`). Le morpion n'est plus nécessaire comme traceur : le test de contrat commun (ADR 0004) s'appuie sur ce jeu et sur un mini-jeu de test.
2. **Les mots sont un fichier JSON du dépôt** (`data/dessine-des-mots/mots.json`, `[{ "mot", "poids" }]`, poids initial 1). Les **augmentations de poids** (+1 à chaque choix d'un mot par un dessinateur) sont comptées en **base** (`mot_choix`) : l'image est immuable et un déploiement écraserait un fichier modifié sur place. Poids effectif = poids du fichier + nombre de choix. `app:mots:exporter` réécrit le fichier avec les poids courants pour les versionner.
3. **Le tirage pondéré est une fonction du domaine** : trois mots distincts, sans remise, proportionnellement au poids, avec la `RandomSource` injectée (rejouable). Le chargement des mots est un port (`Dictionnaire`), adapté par l'infrastructure.
4. **Le dessin est une liste d'actions vectorielles** sur une grille logique de 320 × 240 cases et 16 couleurs ; le serveur **valide les bornes, ordonne, journalise et relaie**, il ne dessine jamais. Les clients rejouent la liste avec **la même rastérisation** (propriété du front, avec des vecteurs d'essai), car un pot de peinture sur un canevas natif donnerait des résultats différents d'un navigateur à l'autre.
5. **Les chronomètres sont des échéances dans l'état de la partie** ; le processus temps réel **interroge la base 4 fois par seconde** (`EcheancesDePartie`, index partiel sur `echeance_le`) et applique l'action système `temps_ecoule` aux parties dont l'échéance est passée (clé d'idempotence `temps-{seq}`). Une minuterie par échéance obligeait à la réarmer à chaque action et au démarrage ; le sondage ne le demande jamais : un redémarrage, une notification perdue ou une partie sans spectateur connecté ne changent rien (précision ≈ 250 ms).
6. **Le barème** (points du devineur selon la rapidité, du dessinateur selon le nombre et la rapidité des devineurs) est une classe unique `Bareme`, réglable sans toucher aux règles.

## Conséquences

- Positives : un jeu complet de bout en bout dès la première livraison ; le dictionnaire s'améliore avec l'usage sans migration de données ; le dessin est rejouable et se reprend après une coupure (journal des actions).
- Négatives : un fichier de 20 000 mots à charger en mémoire (≈ 2 Mo) ; la rastérisation est écrite une fois, côté front, et testée avec des vecteurs partagés ; un tricheur peut écrire des lettres dans son dessin (hors périmètre).
- Garde-fou : test que ni instantané ni événement n'ose contenir le mot avant la révélation ; test statistique du tirage pondéré (graine fixe) ; vérification du fichier de mots en CI (`app:mots:verifier` : 20 000 entrées, unicité sans accents ni casse, alphabet, poids ≥ 1) ; vecteurs de dessin rejoués par les tests du front.

## Alternatives écartées

- **Poids écrits dans le JSON en production** : image immuable, écrasé à chaque déploiement.
- **Mots et poids seulement en base** : le propriétaire veut la liste dans le projet, relisible et versionnée.
- **Canevas natif et pot de peinture sur les pixels du navigateur** : résultats différents selon les écrans (anticrénelage).
- **Envoyer une image (bitmap) à chaque trait** : lourd, non rejouable, non borné.
