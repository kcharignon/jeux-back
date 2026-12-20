---
name: jeux-temps-reel
description: Écrire, tester ou diagnostiquer le serveur WebSocket de `jeux-back` : protocole et contrat JSON Schema, connexion par ticket, salles et diffusion, reprise après coupure, idempotence, processus PHP long (mémoire, connexions de base, arrêt propre), sécurité (Origin, plafonds, vue privée), tests. À utiliser pour tout ticket JB-007, JB-009, JB-012 ou toute modification de `Infrastructure/Realtime/`, de `docs/realtime/` ou du message d'un jeu.
---

# jeux-temps-reel — le serveur WebSocket

Décisions : ADR 0003 (processus, serveur autoritaire), 0005 (protocole), 0007 (ticket), 0004 (jeux). Brouillon du contrat : `docs/realtime/protocole.md`. **Le contrat se modifie avant le code**, dans le même commit.

## 1. Le modèle mental

- Un **processus PHP long** tient les connexions ; c'est un point d'entrée de plus de la **même** application (même image, autre commande). Il ne contient **aucune règle de jeu**.
- Un message entrant = une **intention**. Chaîne : lecture de la trame → taille et schéma → identité de la **connexion** (jamais celle écrite dans le message) → commande ou requête sur les bus → événements de domaine → diffusion **calculée par destinataire**.
- Le **serveur fait autorité** : le client propose, le domaine décide (tour, légalité, aléa, chronomètre).
- Chaque action acceptée est **écrite en base avant** d'être diffusée (journal, ADR 0004) : un redémarrage ne perd rien.

## 2. Écrire un message

1. Décrire le message dans `docs/realtime/protocole.md` et créer son JSON Schema dans `docs/realtime/schemas/` (champs bornés : longueurs, bornes de nombres, listes fermées) + un exemple valide et un invalide dans `docs/realtime/examples/`.
2. Le validateur du serveur refuse tout message qui ne valide pas son schéma **avant** toute logique ; la réponse est `error` avec un code stable, jamais le détail de l'échec.
3. L'adaptateur `Infrastructure/Realtime/` traduit le message en commande ou requête. Pas de `if` de règle de jeu : si tu en écris un, il manque une méthode au domaine.
4. Tests : adaptateur avec doubles de bus (commande construite, `ack`, `error`, schéma refusé, message trop gros), schéma contre exemples, et le message émis par le serveur est lui aussi validé contre son schéma.

## 3. Garanties du protocole à tenir

- **Idempotence** : un `id` d'intention déjà vu renvoie le même accusé et n'a aucun effet de plus (mémoriser les derniers `id` par connexion ou par partie, borné).
- **Séquence** : `seq` croît sans trou par salle et par partie. Un client qui a un trou ou qui revient demande la reprise : événements manquants si disponibles, sinon `snapshot` de **sa** vue qui remplace son état.
- **Un seul écrivain par partie** : deux actions simultanées ne s'appliquent jamais ensemble (séquence attendue vérifiée à l'écriture) ; la seconde est refusée proprement.
- **Vue privée** : rien d'autre que `viewFor(état, joueur)` ne part vers un client ; événements calculés par destinataire ; spectateurs = une vue de plus, jamais l'état complet.
- **Déconnexion ≠ abandon** : une connexion perdue marque le joueur « absent », avec un délai de grâce avant toute conséquence de jeu (décidé par le jeu, mesuré par une échéance en base, pas par un compteur en mémoire).

## 4. Sécurité (à vérifier à chaque ticket)

- `Origin` vérifié à la poignée de main (un seul hôte autorisé). Sans cela, n'importe quel site peut ouvrir une connexion au nom d'un joueur connecté.
- Ticket à usage unique, 30 s, dans le **premier message** (jamais dans l'adresse), `hello` attendu dans les 5 s ; l'uuid du joueur (secret de l'API) n'est jamais accepté ici ni mis dans l'adresse.
- Plafonds : taille d'un message (16 Kio), débit par connexion (seau à jetons), connexions par joueur, joueurs et spectateurs par salle, salles par joueur. Dépassement = message `error` puis fermeture pour les abus répétés.
- Les textes envoyés par un joueur (pseudo, nom de salle) sont des **données** : jamais interprétés, jamais journalisés en clair, affichés par le front comme du texte.
- **Journal** : type du message, taille, code d'erreur, identifiant de connexion. **Jamais** le contenu (il peut contenir une main), le ticket, une adresse complète.
- Une panne inattendue ne fuit jamais un détail au client : `error` générique + journal côté serveur (classe et endroit de l'exception, pas son message).

## 5. Processus long : les pièges de PHP

- **Rien de statique ne survit à un message** sans raison : pas de cache d'agrégats en variable de classe, pas de service qui retient l'utilisateur précédent. Utiliser le mécanisme de remise à zéro des services de Symfony entre deux messages.
- **Doctrine** : `clear()` de l'`EntityManager` après chaque message ; vérifier la connexion avant d'écrire (une base qui redémarre ou une connexion inactive coupée fait échouer le premier message) et la rouvrir ; une exception laisse l'`EntityManager` inutilisable : le fermer et en reprendre un.
- **Mémoire** : surveiller `memory_get_usage()` ; au-delà d'un seuil, **sortie propre** (arrêt annoncé aux clients, fermeture) et laisser le redémarrage automatique du conteneur faire le reste ; ne jamais empiler l'historique de messages en mémoire.
- **Boucle non bloquante** : aucun appel réseau synchrone, `sleep`, grosse boucle ni lecture de fichier volumineux dans le gestionnaire d'un message. Les minuteries (échéance de tour, grâce de reconnexion) passent par la boucle d'événements et **relisent la base** à l'échéance : l'état fait foi, pas le minuteur.
- **Arrêt** : sur `SIGTERM`, cesser d'accepter, envoyer `server.shutdown`, terminer le message en cours, fermer avec le code prévu. Le compose donne un `stop_grace_period` suffisant.
- **Journal** de démarrage et d'arrêt, nombre de connexions et mémoire exposés par une commande de console en lecture seule (aucune route publique).
- **Concurrence entre processus** : l'API HTTP et le processus temps réel écrivent la même base ; les règles de version et de séquence s'appliquent aux deux.

## 6. Tests

- Pyramide (ADR 0008) : le gros de la logique se prouve **sans** WebSocket (règles pures, handlers unitaires). L'adaptateur se teste avec doubles de bus. **Peu** de tests de bout en bout avec un vrai client sur un serveur éphémère : connexion avec ticket, tour de jeu à deux clients, reprise après coupure, plafond atteint, mauvaise origine, ticket rejoué.
- Pas de `sleep` réel : minuteries simulées. Un test qui échoue « une fois sur dix » est un défaut du test (ordre des messages, état partagé), pas un test à relancer.
- **Brancher un contexte au serveur** : un `MessageHandler` (`Infrastructure/Realtime/`, étiquette `app.realtime.handler`, déclare ses types de message, traduit en requêtes ou commandes sur les bus ; une `ExceptionMetier` devient `error`) et, si besoin, une `TacheServeur` (étiquette `app.realtime.tache`, minuteries de fond). Exemples : `Salle` (`SalleMessageHandler`, `DiffuseurDeSalle`) et `Jeu` (`JeuMessageHandler`, `DiffuseurDePartie`, `EcheancesDePartie`). Chaque message du client passe par son schéma (`docs/realtime/schemas/`), chaque message du serveur est rejoué contre le sien dans les tests (`SchemasDuProtocole`).
- **Une partie** : l'abonné suit `partieId` ; la vue est envoyée entière et propre à chaque membre (`game.snapshot`), le dessin à part (`game.dessin` puis `game.event`) ; le client n'envoie jamais ni `temps_ecoule` ni son identité. Les échéances sont **sondées** (250 ms), pas armées : rien à rejouer au démarrage. Un test de bout en bout (`tests/Kernel/PartieEnDirectTest.php`) lit tous les messages d'un devineur et cherche le mot. Une `NotificationsPostgreSQL` n'est **pas partagée** : un `LISTEN` par tâche (`salle`, `partie`).
- Les changements de salle faits par REST arrivent au processus temps réel par le **journal `evenement_salle` + `LISTEN/NOTIFY`** (ADR 0011) ; un membre se désigne par son **identifiant public**, jamais par son pseudo (qui change) ni son uuid (secret).
- Charge : le spike (JB-002) laisse un client de charge reproductible (`docs/realtime/spike/client.php`, commandes dans `docs/realtime/spike-resultats.md`) ; le relancer quand le protocole ou la bibliothèque change. Garder les chiffres dans `docs/realtime/`.

## 7. Diagnostiquer

« Les joueurs ne voient pas l'action de l'autre » : le client a-t-il un trou de `seq` ? l'événement a-t-il été écrit au journal ? la diffusion est-elle calculée pour ce destinataire ? « Ça saute après un déploiement » : le client s'est-il reconnecté avec son dernier `seq` ? `server.shutdown` a-t-il été envoyé ? « La mémoire monte » : connexions fantômes (le ping sert à les fermer), historique en mémoire, `EntityManager` non vidé.
