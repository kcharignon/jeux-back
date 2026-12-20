# Pièges connus (PHP, Symfony, Doctrine, PostgreSQL)

Retours d'expérience d'un projet comparable du propriétaire, écrits ici pour ne pas les redécouvrir. Les noms de classes sont ceux à créer dans ce projet ; rien ici n'existe encore.

## Bus et transactions
- Le bus de commandes est **transactionnel** : une commande qui échoue en cours de route n'écrit rien. Donc un handler **n'attrape pas** une exception pour « continuer » : il annulerait l'atomicité. Un refus normal (« ce n'est pas ton tour ») est une exception de domaine qui remonte ; un cas qui doit **écrire quand même** (par exemple révoquer une session rejouée) rend une valeur (`null`, un résultat) au lieu de lever.
- Une commande peut **rendre une valeur** (par exemple une adresse ou un identifiant calculé) : c'est le résultat du handler, relayé par le bus ; ne pas relire pour la retrouver.
- Une lecture n'écrit jamais, même « pour mettre en cache » : la lecture qui crée = une commande suivie d'une requête.

## Doctrine
- Un **modèle de domaine est une copie** : chaque `find` en construit un neuf, `save()` recopie tout sur l'entité. **Dernier enregistrement gagnant** sauf version vérifiée : toute entité modifiable en concurrence porte une `version` (parties, salles). Un cas d'usage charge un agrégat **une seule fois** ; un écouteur d'événement recharge depuis la base ; on n'enregistre pas un modèle chargé avant un événement qui peut modifier le même agrégat.
- Charger N entités d'un coup : une méthode de préchargement en une requête (l'identity map sert les `find()` suivants sans requête). Jamais N requêtes dans une boucle.
- Pas d'hydratation de modèle pour afficher : Loader et DTO.
- Les migrations ne sont pas auto-chargées par PHPStan : les déclarer dans la configuration d'analyse si un test les lit.

## PostgreSQL
- **Sous-requêtes corrélées** (`EXISTS`, colonne scalaire corrélée) dans une requête qui filtre une grande table : le planificateur multiplie leur coût par le nombre de lignes, franchit le seuil de compilation (JIT) et la requête passe de 2 ms à plusieurs centaines. Préférer une sous-requête **non corrélée** (`IN (SELECT …)`) ou une jointure. Un test de volume le détecte.
- Écritures en masse : une instruction SQL (`INSERT … SELECT`, `UPDATE … WHERE`) plutôt qu'une boucle de `save()` ; penser à la version (+1) dans la même instruction.
- Chaque nouvelle table ou colonne qui désigne un joueur (`owner`, `player`, `creator`, `user`) est ajoutée à l'effacement du joueur et au test de couverture correspondant : **aucune clé étrangère n'impose l'effacement**, il faut le coder.

## Limiteurs de débit et verrous
- Un compteur de débit se **lit et s'écrit sous verrou** (sinon deux requêtes simultanées lisent la même valeur) ; ne jamais prendre un verrou de cette fabrique à l'intérieur d'un autre ; une section critique longue prend un verrou à part. Un test avec de **vrais processus** le prouve.
- Une adresse IP sert toujours de clé par une fonction unique : IPv6 comptée par son préfixe /64, IPv4 mappée en IPv4. Jamais `getClientIp()` seul.
- Le premier plafond qui s'applique est celui de la **route la moins chère à attaquer** (public, sans jeton) : avant toute vérification coûteuse.

## Jetons et mots de passe
- Jeton opaque (ticket WebSocket) = 32 octets aléatoires, base64url, stocké **haché** (SHA-256), comparé en temps constant, jamais journalisé. L'uuid v7 du joueur (ADR 0007) est un secret aussi : jamais dans une réponse destinée à un autre joueur, une adresse, un journal ni un message d'erreur ; uuid inconnu et uuid expiré donnent le même `401 NON_AUTHENTIFIE`.
- Une route publique répond **la même chose** que l'objet existe ou non (pas d'énumération), et égalise autant que possible le temps de réponse.

## Tests
- `phpunit.dist.xml` est la référence (pas de copie locale périmée). Une base par processus en parallèle (`TEST_TOKEN` ajouté au nom de la base) ; un test qui n'échoue qu'en parallèle partage un état hors base (le dossier temporaire du système est commun aux processus).
- Les bornes de durée de quelques tests sont élargies sous couverture ; ne jamais les supprimer.
- Un test ne doit rien écrire sur la sortie ; les mesures passent par un rapport activable par variable d'environnement.

## Dépendances
- Une mineure de Symfony n'est maintenue que quelques mois : **contraindre `symfony/*` à une seule mineure** et planifier la montée ; les majeures de dépendances se font à la main, une PR par chantier.
- `composer audit` en CI ; une PR de dépendances ne se fusionne que verte, **sans notice ni dépréciation**.
- Image Docker : version de PHP/FrankenPHP épinglée par tag complet ; paquets `apt` non épinglés.

## Documentation
- Les chiffres écrits dans les ADR (plafonds, durées) sont des valeurs de départ **mesurées plus tard** ; les rendre testables (constante nommée + test) plutôt que de les répéter dans trois fichiers.
- Éditer un fichier par script (remplacement global) : relire le diff, surtout autour de `$` et des caractères spéciaux.
