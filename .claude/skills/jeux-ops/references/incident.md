# Ça ne marche plus

Une étape à la fois, lecture seule d'abord. Le propriétaire lance les commandes et colle les résultats.

## 1. Le site ne répond pas
1. `docker compose ps` : quels services sont arrêtés ou redémarrent en boucle ?
2. `docker compose logs --tail 100 <service>` : la dernière erreur, jamais plus.
3. Mémoire : `free -m`, `dmesg -T | grep -i oom | tail` (un conteneur tué par manque de mémoire redémarre en boucle).
4. Bordure : le certificat est-il valide ? le DNS pointe-t-il bien ? (`dig +short soiree-jeux.kantin.eu`).

## 2. Les parties se coupent ou se désynchronisent
- Le processus `realtime` a-t-il redémarré ? (heure de démarrage dans `docker compose ps`, journaux de sortie propre « mémoire » ?)
- Les clients se reconnectent-ils avec leur dernier `seq` ? Une partie reprend-elle depuis le journal ? Voir la section « Diagnostiquer » du skill `jeux-temps-reel`.
- Une base qui a redémarré fait échouer le premier message : normal une fois, anormal en boucle.

## 3. Retour arrière du code
- Le déploiement revient seul à la version précédente si le contrôle de santé échoue.
- À la main : `./deploy.sh back vX.Y.Z-précédente` (le script sauvegarde, remplace le code et contrôle). **Le schéma ne revient pas** : une migration doit déjà être compatible (ADR 0009 décision 8).

## 4. Restaurer la base
**Décision humaine, jamais automatique.** Dire au propriétaire ce qui sera perdu (tout ce qui s'est passé depuis la sauvegarde), arrêter l'API et le temps réel, restaurer dans une base neuve, vérifier, remettre en service. Détail à écrire dans `docs/production.md` par JB-010 et **essayé une fois avant la mise en production**.

## 5. Après l'incident
Une phrase dans `docs/production.md` (« Incidents ») : ce qui s'est passé, la cause, ce qui change pour que ça n'arrive plus.
