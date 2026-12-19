# Questions au propriétaire

Règle du produit : **ne demander que ce qui est bloquant**. Quand un choix a un défaut raisonnable, on l'applique, on note la décision et sa raison ici, et elle reste réversible. Poser les questions **en français simple, une à la fois**, avec le défaut proposé (le propriétaire n'est pas anglophone natif et n'est pas devops).

| N° | Question | Défaut proposé | Bloquant ? | Décision |
|---|---|---|---|---|
| Q1 | Quels jeux, et dans quel ordre ? | Un jeu traceur très simple (morpion) pour valider la chaîne, puis un jeu à information cachée (cartes) | **Oui** pour JB-011 | — |
| Q2 | Combien de joueurs par salle, et des spectateurs ? | 2 à 8 joueurs selon le jeu, spectateurs permis en lecture seule | Non | — |
| Q3 | Comptes ou invités ? | Invités par pseudo et code de salle ; comptes plus tard (ADR 0007) | Non, mais conditionne JB-005 | — |
| Q4 | Langue du produit ? | Français seul, tutoiement | Non | — |
| Q5 | Garder l'historique des parties et des classements ? | Non au départ ; le journal d'actions est gardé 30 jours pour comprendre une réclamation | Non | — |
| Q6 | Chat entre joueurs ? | Non au départ (les joueurs sont ensemble en vocal par ailleurs) | Non | — |
| Q7 | Où héberger : sur le droplet existant (A) ou un droplet dédié (B) ? (ADR 0009) | Décider après la mesure de mémoire du spike JB-002 ; B si la mémoire est serrée | **Oui** pour JB-010 | — |
| Q8 | Nom et logo du produit | « Soirée jeux », sans logo au départ ; le propriétaire pourra fournir un logo | Non | — |
| Q9 | Un déploiement peut-il interrompre une soirée en cours ? | Non : déployer hors des soirées, les parties reprennent de toute façon (ADR 0004 et 0005) | Non | — |
| Q10 | Filtre de pseudos grossiers ? | Non au départ | Non | — |
| Q11 | Où garder une copie de sauvegarde hors du serveur ? | À proposer au propriétaire (stockage objet de l'hébergeur ou un disque à lui) | **Oui** pour la mise en production | — |
| Q12 | Quand le propriétaire autorise-t-il les fusions de PR sur ces deux dépôts ? | Il le dit une fois par dépôt ; jusque-là, PR ouverte et on s'arrête | Non | — |
