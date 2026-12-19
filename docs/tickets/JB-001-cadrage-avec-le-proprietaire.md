# JB-001 — Cadrage : valider les ADR proposés et trancher les questions bloquantes

**Type** : séance avec le propriétaire (aucun code). **Effort conseillé** : élevé, c'est ce qui oriente tout le reste.

## Contexte

Le terrain a été préparé sans code ni échange détaillé : les ADR 0002 à 0009 sont `Proposed`. Le propriétaire n'est pas devops et n'est pas anglophone natif : une question à la fois, en français simple, avec le défaut proposé.

## À faire

1. Lire `CLAUDE.md`, `docs/adr/README.md`, les ADR 0001 à 0009, `docs/questions-ouvertes.md`, `docs/realtime/protocole.md`.
2. Présenter au propriétaire, un ADR à la fois, **ce qui change pour lui** (pas la théorie) : accepter, amender ou refuser. Passer le statut à `Accepted` et dater.
3. Poser les questions **bloquantes** de `docs/questions-ouvertes.md` (Q1, Q7, Q11) et noter la décision dans la dernière colonne ; appliquer le défaut pour les autres et le dire.
4. Demander **une fois** : peut-on fusionner les PR sur ce dépôt quand la CI est verte (Q12) ? Noter la réponse dans `CLAUDE.md`.
5. Vérifier avec lui, par lecture seule sur le serveur, la taille et la charge de l'hébergement existant (`free -m`, `docker stats --no-stream`, `df -h`) : c'est lui qui lance la commande et colle le résultat. Ne jamais lui demander un secret.
6. Mettre à jour `docs/roadmap.md` (cocher, ajuster l'ordre) et committer.

## Critères d'acceptation

- Aucun ADR ne reste `Proposed` sans une phrase qui dit pourquoi.
- Q1, Q7 et Q11 ont une décision ou une date de décision.
- La règle de fusion est écrite dans `CLAUDE.md`.
