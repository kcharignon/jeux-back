# 0011 — Événements de salle : de l'API REST au processus temps réel

- **Statut** : Accepted (conception de JB-007, 2026-12-20 ; décision technique prise sous la délégation du propriétaire, qui a demandé d'avancer en autonomie jusqu'au test local ; réversible tant que le code de l'étape 1 n'est pas fusionné)
- **Date** : 2026-12-20
- **Liens** : [0003](0003-temps-reel-serveur-autoritaire.md), [0005](0005-protocole-temps-reel-et-contrat.md), [0007](0007-identite-et-sessions.md), [spike JB-002](../realtime/spike-resultats.md), ticket JB-007

## Contexte

Le front crée, rejoint, quitte une salle et change de pseudo **par l'API REST** (processus HTTP, sans état). Les connexions WebSocket sont tenues par **un autre processus** (ADR 0003). Quand Alice change de pseudo par REST, Bruno, connecté en WebSocket, doit le voir **tout de suite** et sans trou, même s'il se reconnecte entre-temps (ADR 0005 : numéros de séquence, reprise). Les ADR ne disent pas comment un changement fait par le processus HTTP arrive au processus temps réel. Redis est écarté (ADR 0003 point 4, ADR 0007 point 5). Autre fait : depuis JB-013 le **pseudo n'est plus une clé** d'un membre ; un événement doit désigner un membre autrement.

## Décision

1. **Un journal d'événements par salle, écrit dans la même transaction que le changement** (patron « outbox »). Table `evenement_salle (salle_id, seq, type, donnees jsonb, cree_le)`, clé `(salle_id, seq)`, suppression en cascade avec la salle. `seq` est un compteur **sans trou par salle** (colonne `salle.derniere_seq`, incrémentée sous le verrou de la ligne de salle que les commandes de `Salle` prennent déjà). Un changement annulé n'émet donc jamais d'événement, et un événement n'existe jamais sans son changement.
2. **L'agrégat `Salle` lève des événements de domaine** (`MembreArrive`, `MembreParti` avec le nouvel hôte éventuel, `MembreRenomme`) ; le repository PostgreSQL les écrit au journal en même temps que l'agrégat. Aucune logique de diffusion dans le domaine.
3. **Réveil par `LISTEN / NOTIFY` de PostgreSQL** : la même transaction fait `pg_notify('salle', <code de la salle>)`, livré **à la validation** (le code, que le client connaît et que le temps réel utilise pour ses abonnements ; l'identifiant interne ne sort pas du back). Le processus temps réel écoute sur **une connexion dédiée**, lit le journal depuis le dernier `seq` livré de chaque salle qui a des abonnés, et diffuse. Le `NOTIFY` ne porte aucune donnée : il réveille, le journal fait foi. **Filet** : relecture du journal toutes les 5 secondes, pour qu'une notification perdue (reconnexion de la base) coûte au plus 5 secondes.
4. **Reprise** : à `room.join`, le client donne son dernier `seq` ; le serveur renvoie les événements `seq > dernier` s'ils sont encore au journal, sinon un **instantané** de la salle (ADR 0005 point 5). L'état REST d'une salle porte le `seq` courant : le client qui lit en REST puis ouvre le WebSocket n'a **aucun trou**.
5. **Identifiant public de membre** (réponse à la question Q18) : chaque membre reçoit à son arrivée un identifiant **opaque et aléatoire** (8 caractères de l'alphabet des codes de salle, tiré par `RandomSource`), stable tant qu'il est dans la salle (un renommage le garde, un départ puis un retour en donne un autre). Il relie REST, événements et interface ; l'uuid du joueur reste secret et ne sort jamais. L'API REST l'ajoute à `JoueurDansSalle` (`id`) et ajoute `seq` à `Salle` : changements **compatibles** (champs ajoutés).
6. **La présence n'est pas durable** : « connecté / déconnecté » est un état du processus temps réel (qui tient les connexions), diffusé tel quel (`room.presence`, liste des membres connectés), jamais écrit au journal. Elle repose sur le battement de cœur de l'ADR 0005 ; elle donne au front de quoi griser un joueur absent (question Q17).
7. **Bornes** : 500 événements au plus gardés par salle (les plus anciens sont supprimés par la purge) ; un client trop en retard reçoit un instantané. Les événements de salle sont **publics aux membres** : pseudo et identifiant public, jamais d'uuid.
8. **Les parties (JB-008) auront leur propre journal** (`evenement_partie`, ADR 0004) suivant la même mécanique ; ce n'est pas l'objet de cet ADR.

## Conséquences

- Positives : aucune infrastructure de plus (PostgreSQL seul) ; reprise et idempotence gratuites (le journal est la source) ; le processus temps réel peut redémarrer sans perdre un événement ; une seule règle pour tous les types d'événements ; le REST reste utilisable seul (le front d'aujourd'hui, qui relit toutes les 3 s, continue de marcher).
- Négatives : une écriture de plus par changement de salle (négligeable : quelques-uns par minute) ; une connexion de base de plus, longue, côté temps réel ; `LISTEN/NOTIFY` suppose **un seul processus temps réel** (déjà la règle) et ne traverse pas un pooler de connexions en mode transaction (PgBouncer) : aucun n'est prévu.
- Garde-fou : test d'intégration « un changement validé émet exactement un événement, un changement annulé n'en émet aucun » ; test que `seq` n'a pas de trou sous deux écritures concurrentes ; test que l'événement ne contient jamais d'uuid de joueur (la même discipline que `testAucuneReponseNeContientDIdentifiantDeJoueur`).

## Alternatives écartées

- **Redis pub/sub** : un service de plus ; les ADR 0003 et 0007 le réservent à plusieurs processus temps réel.
- **Tout faire passer par le WebSocket** (les changements de salle comme des intentions) : le front fonctionne déjà par REST, et un client sans WebSocket (réseau d'entreprise, panne) doit pouvoir jouer sa salle.
- **`NOTIFY` seul, sans journal** : un client qui se reconnecte perd les événements survenus entre-temps ; la reprise de l'ADR 0005 devient impossible.
- **Relecture périodique seule (sans `NOTIFY`)** : latence d'une période entière, ou charge inutile à période courte.
- **Pseudo comme identifiant d'un membre** : faux depuis le renommage (JB-013).
