# 0003 — Temps réel : WebSocket, serveur autoritaire, même code, processus séparé

- **Statut** : Accepted (le choix de la bibliothèque est tranché par le spike JB-002, 2026-12-20 : `amphp/websocket-server` 4 ; mesures dans [`docs/realtime/spike-resultats.md`](../realtime/spike-resultats.md))
- **Date** : 2026-12-19
- **Liens** : [0004](0004-moteur-de-regles-et-journal-d-actions.md), [0005](0005-protocole-temps-reel-et-contrat.md), [0009](0009-deploiement-et-hebergement-partage.md), skill `/jeux-temps-reel`

## Contexte

Les jeux se jouent en direct à plusieurs : chaque action d'un joueur doit arriver aux autres en moins d'une seconde. Le propriétaire demande du **WebSocket**. PHP classique (une requête = un processus qui meurt) ne garde pas de connexion ouverte : il faut un **processus long** qui tient les connexions. Le serveur d'hébergement est petit (voir ADR 0009).

## Décision

1. Les connexions WebSocket sont tenues par **un processus PHP long**, lancé par une commande Symfony dédiée, dans **un conteneur à part** construit **à partir de la même image** que l'API (même code, autre commande). L'API HTTP reste un service sans état.
2. **Le serveur fait autorité.** Le client envoie une *intention* (« je joue la carte 12 »), jamais un résultat. Le domaine vérifie : joueur identifié par la connexion, son tour, action légale. Le client ne décide ni de l'ordre, ni de l'aléa, ni de ce qu'il voit.
3. L'adaptateur WebSocket (`Infrastructure/Realtime/`) **ne contient aucune règle de jeu** : il authentifie la connexion, valide l'enveloppe du message, transforme le message en commande ou en requête sur les mêmes bus que l'API, puis diffuse les événements de domaine aux joueurs concernés.
4. **Un seul processus temps réel** au départ (pas de bus de messages entre plusieurs). Si un jour il en faut plusieurs, Redis pub/sub fera l'objet d'un nouvel ADR ; ne pas l'anticiper.
5. **L'état d'une partie est durable** : chaque action acceptée est écrite en base (journal, ADR 0004) avant d'être diffusée. Le redémarrage du processus (déploiement, panne) ne perd aucune partie : les clients se reconnectent et reprennent (ADR 0005).
6. **Bibliothèque : `amphp/websocket-server` 4** (pur PHP, sur `amphp/http-server` 3 et Revolt), choisi par le spike JB-002 parmi Workerman, Ratchet, Swoole, OpenSwoole et AMPHP, mesuré sur l'image du projet (PHP 8.5 ZTS). Il fournit déjà la vérification d'`Origin`, le plafond de débit par connexion, la taille maximale des messages, le battement de cœur et l'arrêt avec trame de fermeture (ADR 0005) ; aucune extension à compiler ; un gestionnaire de client est une classe testable avec un faux client. **Repli : Workerman 5**, derrière le même adaptateur `Infrastructure/Realtime/`. La mémoire n'a pas départagé les candidats (82 Ko par connexion pour AMPHP ; le noyau Symfony pèse ≈ 43 Mo, le processus ≈ 60 Mo au repos, ≈ 68 Mo à 100 joueurs). **Ne jamais activer les coroutines ni les hooks d'une extension** : ils entrelacent les messages sur la même connexion de base. Critères d'origine : mémoire par connexion sur un petit serveur, compatibilité avec la version de PHP du projet, maintenance active (**à vérifier à la date du spike**), cohabitation avec Doctrine (pas de coroutines si l'ORM n'est pas prévu pour), arrêt propre sur `SIGTERM`, tests faciles. Le chiffrement TLS est fait par la bordure : le processus parle en clair sur le réseau interne.
7. **Processus long = discipline** : aucun état statique de requête, `EntityManager` vidé après chaque message et connexion à la base vérifiée, mémoire surveillée avec sortie propre au-delà d'un seuil (le redémarrage automatique du conteneur prend le relais), aucun appel bloquant dans la boucle (HTTP externe, `sleep`, gros calcul).

## Conséquences

- Positives : une seule base de code ; les cas d'usage sont testés une fois pour les deux entrées ; la reprise après redémarrage est prévue dès le départ.
- Négatives : un service de plus à exploiter ; une bibliothèque peu publiée (dernière version 2023, dépendances à jour) dont le repli est prévu ; les fuites mémoire et les connexions de base mortes deviennent des sujets ; le protocole est un contrat à tenir.
- Garde-fou : Deptrac (rien de `Domain` ni d'`Application` ne dépend de `Infrastructure/Realtime`), tests de l'adaptateur avec des doubles de bus, un petit nombre de tests de bout en bout avec un vrai client WebSocket, mesure de mémoire du spike gardée dans `docs/realtime/`.

## Alternatives écartées

- **Mercure / Server-Sent Events** + `POST` pour les actions : très bon pour du tour par tour, mais ce n'est pas du WebSocket, que le propriétaire demande ; à ne rouvrir que si le spike montre que le WebSocket ne tient pas sur le serveur.
- Un service temps réel dans un autre langage (Node, Go) → le propriétaire veut du PHP ; deux bases de code à tenir.
- Un service tiers (Pusher, Ably, Soketi) → dépendance, coût et données hors de chez lui ; la logique de jeu resterait à écrire.
- Sondage HTTP (polling) → latence et charge inutiles.
