# 0005 — Protocole temps réel versionné, contrat en JSON Schema

- **Statut** : Proposed
- **Date** : 2026-12-19
- **Liens** : [0003](0003-temps-reel-serveur-autoritaire.md), [0007](0007-identite-et-sessions.md), `docs/realtime/protocole.md`, skill `/jeux-temps-reel`, `jeux-front/docs/adr/0004-client-temps-reel.md`

## Contexte

Le back et le front sont deux dépôts. Le WebSocket n'a pas d'équivalent d'OpenAPI : sans contrat écrit et vérifié par les deux côtés, ils divergent en silence. Un navigateur sur téléphone perd souvent sa connexion (écran verrouillé, changement de réseau) : la reprise doit être un cas nominal.

## Décision

1. **Le protocole est un contrat versionné** : `docs/realtime/protocole.md` (texte) et `docs/realtime/schemas/*.json` (JSON Schema de chaque message), propriété du back. Le front fige une copie à un commit précis, en génère ses types et la vérifie en CI.
2. **Enveloppe commune** à tout message : `v` (version du protocole, entier), `type` (chaîne stable en minuscules), `id` (identifiant fourni par l'émetteur pour les messages client qui attendent un accusé), `seq` (numéro croissant par salle ou par partie pour les messages serveur), `payload` (objet, borné par le schéma du type). Un message qui ne valide pas son schéma est refusé avant toute logique.
3. **Client → serveur** : des *intentions*. Chaque intention a un `id` ; le serveur répond toujours par un accusé `ack` (même `id`) ou une erreur `error` (même `id`, code stable en majuscules). Rejouer une intention déjà vue (même `id`) est sans effet et renvoie le même accusé : **idempotence**.
4. **Serveur → client** : des *événements* numérotés. Le client garde le dernier `seq` reçu. Un trou de séquence déclenche une demande de resynchronisation.
5. **Reprise** : à la reconnexion, le client envoie son dernier `seq` ; le serveur renvoie les événements manquants s'il les a, sinon un **instantané** complet de la vue de ce joueur. Le client remplace alors son état. Aucun état de partie n'est jamais « deviné » côté client.
6. **Connexion** : voir l'ADR 0007 (ticket à usage unique). Le serveur vérifie l'en-tête `Origin` à la poignée de main et refuse tout autre hôte que celui du produit.
7. **Bornes** (valeurs de départ, à ajuster par mesure) : message client 16 Kio au plus, débit par connexion limité (seau à jetons, par exemple 20 messages par seconde en rafale de 40), 8 connexions par utilisateur, nombre de joueurs et de spectateurs par salle limité, ping serveur toutes les 25 s et fermeture d'une connexion muette au-delà de 60 s.
8. **Codes de fermeture** distincts pour : ticket invalide, protocole non supporté, plafond atteint, arrêt du serveur (le client se reconnecte avec une attente croissante et un peu d'aléa). Un client dont `v` n'est pas supporté reçoit une erreur claire qui l'invite à recharger la page.
9. **Évolution** : ajouter un champ facultatif ou un type de message est compatible ; retirer ou changer le sens d'un champ exige un nouveau `v` et une période où les deux sont servis.
10. **Journal** : ni le contenu des messages (il peut contenir une main cachée), ni le ticket, ni l'adresse complète d'un joueur ne sont journalisés ; seulement le type, la taille, le code d'erreur et un identifiant de connexion.

## Conséquences

- Positives : deux dépôts qui ne dérivent pas ; reprise et idempotence testables ; surface d'attaque bornée.
- Négatives : un schéma à écrire par message ; deux versions à servir lors d'un changement cassant.
- Garde-fou : test du back qui valide chaque message émis contre son schéma ; CI du front qui vérifie sa copie du contrat ; fixtures partagées (exemples de messages) rejouées des deux côtés.

## Alternatives écartées

- Messages libres sans schéma → divergence silencieuse entre les dépôts.
- Protocole binaire → illisible à déboguer, aucun gain nécessaire à cette échelle.
- Confier l'ordre au client → triche et incohérences.
