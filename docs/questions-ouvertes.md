# Questions au propriétaire

Règle du produit : **ne demander que ce qui est bloquant**. Quand un choix a un défaut raisonnable, on l'applique, on note la décision et sa raison ici, et elle reste réversible. Poser les questions **en français simple, une à la fois**, avec le défaut proposé (le propriétaire n'est pas anglophone natif et n'est pas devops).

| N° | Question | Défaut proposé | Bloquant ? | Décision |
|---|---|---|---|---|
| Q1 | Quels jeux, et dans quel ordre ? | Un jeu traceur très simple (morpion) pour valider la chaîne, puis un jeu à information cachée (cartes) | **Oui** pour JB-011 | **Premier jeu tranché le 2026-12-20** : « Dessine des mots » (ADR 0012, `docs/jeux/dessine-des-mots.md`), à la place du morpion. Le jeu suivant reste à choisir. |
| Q2 | Combien de joueurs par salle, et des spectateurs ? | 2 à 8 joueurs selon le jeu, spectateurs permis en lecture seule | Non | **Appliqué pour Dessine des mots (2026-12-20)** : 2 à 8 joueurs, qui arrive après le lancement regarde. |
| Q3 | Comptes ou invités ? | Invités par pseudo et code de salle ; comptes plus tard (ADR 0007) | Non, mais conditionne JB-005 | **Tranchée le 2026-12-19** : pas de compte, joueurs et salles temporaires (8 h), uuid v7 gardé par le front dans le `localStorage` (ADR 0007) |
| Q4 | Langue du produit ? | Français seul, tutoiement | Non | — |
| Q5 | Garder l'historique des parties et des classements ? | Non au départ ; le journal d'actions est gardé 30 jours pour comprendre une réclamation | Non | — |
| Q6 | Chat entre joueurs ? | Non au départ (les joueurs sont ensemble en vocal par ailleurs) | Non | — |
| Q7 | Où héberger : sur le droplet existant (A) ou un droplet dédié (B) ? (ADR 0009) | Décider avec la mesure du spike JB-002 (fait : le projet pèse ≈ 280 Mo, voir `docs/realtime/spike-resultats.md`) ; il manque la mémoire déjà utilisée sur le droplet existant : B si elle dépasse ≈ 70 % de la RAM avec ce projet | **Oui** pour JB-010 | — |
| Q8 | Nom et logo du produit | « Soirée jeux », sans logo au départ ; le propriétaire pourra fournir un logo | Non | — |
| Q9 | Un déploiement peut-il interrompre une soirée en cours ? | Non : déployer hors des soirées, les parties reprennent de toute façon (ADR 0004 et 0005) | Non | — |
| Q10 | Filtre de pseudos grossiers ? | Non au départ | Non | — |
| Q11 | Où garder une copie de sauvegarde hors du serveur ? | À proposer au propriétaire (stockage objet de l'hébergeur ou un disque à lui) | **Oui** pour la mise en production | — |
| Q12 | Quand le propriétaire autorise-t-il les fusions de PR sur ces deux dépôts ? | Il le dit une fois par dépôt ; jusque-là, PR ouverte et on s'arrête | Non | **Tranchée le 2026-12-20** : tout passe par pull request, l'assistant fusionne en squash quand la CI est verte (CLAUDE.md, « Git et livraison »). La protection de `main` sur GitHub reste à régler par le propriétaire. |
| Q13 | Base des données temporaires : Redis ou PostgreSQL ? | PostgreSQL | Non | **Décidée le 2026-12-19 (par l'agent, sur délégation du propriétaire)** : PostgreSQL, voir ADR 0007 point 5. Réversible : l'accès passe par des ports. |
| Q14 | Mot pour « lobby » dans le code, l'API et les codes d'erreur ? | « salle » (glossaire du front) | Non | **Tranchée le 2026-12-19** : `salle`. |
| Q15 | Langue du code ? | Anglais (première version de ce guide) | Non | **Tranchée le 2026-12-19** : français sans accent, sauf termes techniques (ADR 0002 point 8). La langue du code du **front** n'est pas tranchée : à demander au propriétaire. |
| Q16 | Un joueur peut-il être dans plusieurs salles à la fois ? Taille de la salle ? Forme du lien ? | Une seule salle à la fois (rejoindre en fait quitter une autre) ; 8 joueurs ; code de 6 caractères sans lettres ambiguës, lien `/salle/{code}` | Non | **Défauts appliqués le 2026-12-19**, réversibles (ADR 0007 points 8 et 9, contrat OpenAPI). |
| Q17 | Joueurs fantômes : un ami qui rouvre le lien dans un autre navigateur devient un nouveau joueur et son ancienne place reste occupée. Libérer les membres inactifs, ou laisser l'hôte exclure ? | À traiter avec la présence du temps réel (JB-007) ; au plus tard JB-012 | Non | — (risque noté dans l'ADR 0007) |
| Q18 | Aperçu public d'une salle avant le pseudo (« Léa t'invite », `GET /salles/{code}/apercu`) ? Identifiant public opaque par joueur dans une salle, pour relier REST et WebSocket ? | Non pour l'aperçu (ajout compatible plus tard) ; l'identifiant public se décide avec JB-007 | Non | Reportées le 2026-12-19 (demandes D3 et D9 de l'agent front) |
