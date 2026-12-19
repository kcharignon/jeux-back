# 0001 — Deux dépôts distincts, un sous-domaine, un hébergeur partagé

- **Statut** : Accepted (décision du propriétaire, 2026-12-19)
- **Date** : 2026-12-19
- **Liens** : [0009](0009-deploiement-et-hebergement-partage.md), `jeux-front/docs/adr/0001-stack-du-front.md`

## Contexte

Le propriétaire veut des jeux de société en ligne, en temps réel, pour ses proches. Il possède déjà le nom de domaine `kantin.eu` et un hébergement chez DigitalOcean où tourne un autre projet, sans lien avec celui-ci. Il ne veut pas acheter un nouveau nom de domaine.

## Décision

1. Le produit s'appelle **Soirée jeux** et vit sur **`soiree-jeux.kantin.eu`** : un sous-domaine, donc un simple enregistrement DNS de plus, aucun nouveau nom de domaine.
2. Il y a **deux dépôts distincts** : `jeux-back` (PHP : API JSON et serveur temps réel WebSocket) et `jeux-front` (Vue 3 : SPA). Chaque dépôt a sa CI, ses images, ses ADR et ses skills et se comprend seul.
3. **Le back possède le contrat** : OpenAPI pour le REST, JSON Schema pour le WebSocket. Le front en fige une copie à un commit précis du back et en génère ses types. Un changement de contrat sort d'abord côté back, compatible avec l'ancien front.
4. Le projet est hébergé chez **le même hébergeur** que l'autre projet du propriétaire. Ce projet-ci **ne lit pas, ne modifie pas et ne dépend pas** du code ou des dossiers de l'autre. Seule la bordure HTTPS (le service qui reçoit les requêtes d'Internet) peut être partagée ; la façon de cohabiter est dans l'ADR 0009.
5. Même origine pour le navigateur : le front, l'API (`/api`) et le WebSocket (`/ws`) sont servis sous le même nom d'hôte, sans CORS.

## Conséquences

- Positives : aucun coût de domaine ; deux dépôts indépendants se déploient séparément ; une même origine simplifie les cookies et la sécurité.
- Négatives : deux CI, un contrat à tenir synchronisé à la main (garde-fou : le front vérifie sa copie du contrat en CI) ; la cohabitation avec l'autre projet impose des contraintes (ADR 0009).
- Garde-fou : la copie du contrat dans le front est vérifiée par sa CI ; `make openapi-check` côté back.

## Alternatives écartées

- Un seul dépôt (monorepo) → refusé par le propriétaire (« deux projets distincts »).
- Un nouveau nom de domaine → refusé (coût).
- Un sous-domaine par rôle (`api.`, `ws.`) → plus de CORS, plus de certificats et de cookies à régler, aucun bénéfice ici.
