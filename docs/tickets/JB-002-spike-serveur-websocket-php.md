# JB-002 — Spike : choisir le serveur WebSocket PHP et mesurer la mémoire

**Type** : spike borné (une demi-journée de travail, pas un chantier). **Effort conseillé** : élevé. Ne pas livrer de fonctionnalité : livrer une **décision mesurée**.

## Contexte

ADR 0003. Le serveur d'hébergement est petit (peut-être 1 Go de RAM) et partagé : la mémoire par connexion et au repos décide du choix A ou B de l'ADR 0009.

## À faire

1. Établir la liste des candidats **à la date du jour** (version de PHP du projet prise en charge, dernière version publiée, activité du dépôt, licence) : serveurs en PHP pur sur boucle d'événements (par exemple Ratchet / ReactPHP, Workerman) et serveurs par extension (Swoole, OpenSwoole). Ne rien affirmer de mémoire : vérifier à la source.
2. Pour chacun, un prototype jetable (dans un dossier hors du futur code, jamais fusionné) : une salle d'écho avec diffusion à N clients, un client de charge.
3. Mesurer dans le conteneur (pas sur la machine du développeur) : mémoire au repos, mémoire à 50, 200 et 500 connexions inactives, latence de diffusion, comportement à l'arrêt `SIGTERM`, reprise après coupure du réseau d'un client.
4. Vérifier la cohabitation avec Doctrine (connexion de base qui meurt, `EntityManager` vidé, aucune coroutine non prévue) et avec le conteneur d'une image FrankenPHP ou PHP-CLI (extension à compiler ?).
5. Écrire `docs/realtime/spike-resultats.md` (tableau des mesures, choix, raison, risques) et passer l'ADR 0003 à `Accepted` avec le choix. Donner au propriétaire l'estimation de mémoire pour l'ADR 0009.

## Critères d'acceptation

- Un choix argumenté par des chiffres, reproductibles (commandes dans le document).
- Une estimation « mémoire pour 20 joueurs en même temps » et « pour 100 ».
- Aucun code du prototype dans `src/`.

## Réalisé (2026-12-20)

- **Choix : `amphp/websocket-server` 4**, repli Workerman 5. Cinq candidats prototypés et mesurés sur l'image du projet (PHP 8.5.14 ZTS) ; tout est dans [`docs/realtime/spike-resultats.md`](../realtime/spike-resultats.md), prototypes jetables dans `docs/realtime/spike/` (hors `src/`, hors qualité).
- **Mémoire** : ne départage pas les candidats (de 5 à 82 Ko par connexion) ; le noyau Symfony pèse ≈ 43 Mo. Processus temps réel ≈ 60 Mo au repos, ≈ 62 Mo à 20 joueurs, ≈ 68 Mo à 100. Projet entier ≈ 280 Mo.
- **Découvertes à reprendre dans JB-007** : (1) la connexion de base coupée fait échouer un message (`ConnectionLost`), le suivant réussit : rejouer une fois ; (2) Swoole entrelace les messages dès qu'on active les hooks : écarté en partie pour cela ; (3) Ratchet 0.4.4 émet des `Deprecated` sous PHP 8.5 : écarté ; (4) AMPHP : arrêt propre avec trame de fermeture, mesuré à 3 s pour 450 connexions, `stop_grace_period` ≥ 10 s.
- ADR 0003 passe à `Accepted` avec ce choix, ADR 0010 point 5 confirmé (aucune extension), ADR 0009 reçoit les chiffres. Reste à faire côté propriétaire : la mémoire déjà utilisée sur le droplet existant, pour trancher A ou B (Q7).
