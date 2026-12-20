# 0006 — API REST `/api/v1`, erreurs en codes, contrat OpenAPI versionné

- **Statut** : Proposed
- **Date** : 2026-12-19
- **Liens** : [0002](0002-architecture-hexagonale-cqrs.md), [0007](0007-identite-et-sessions.md), skill `/jeux-dev`

## Contexte

Le front est une SPA qui parle au back par JSON. Hors temps réel (créer ou rejoindre une salle, lire le catalogue de jeux, son profil), l'API REST suffit.

## Décision

1. Préfixe **`/api/v1`**, chemin complet écrit dans chaque `#[Route]`. Un controller par route, suffixe `ApiController`, dossier `Infrastructure/Http/Api/{UseCase}/`. Il n'appelle que les interfaces des bus : lecture par `QueryBusInterface::ask()`, écriture par `CommandBusInterface::dispatch()`. Aucune logique métier, aucun repository, aucun loader.
2. **Entrées** : `#[MapQueryString]` / `#[MapRequestPayload]` sur des objets `readonly` validés (`Assert\…`), `validationFailedStatusCode` explicite. **400 `REQUETE_INVALIDE` pour un corps mal formé ou de mauvais type, 422 réservé aux règles métier** (un pseudo trop court est `422 PSEUDO_INVALIDE`, décidé par le domaine) ; l'écouteur d'erreurs traduit en 400 un 422 de validation du noyau, pour que le contrat n'ait qu'un cas. Les nombres reçus sont bornés dans le corps ET dans le modèle de domaine, qui est la garde finale.
3. **Sorties** : lecture = le DTO de la requête ; liste = `{member: [...], totalItems: N}` ; écriture = `204` ou `201` + `Location`. **API de type BFF** (décision du propriétaire, 2026-12-19) : quand le front a besoin du résultat pour son écran suivant, une écriture rend la ressource obtenue (`201` + `Location` + corps à la création, `200` + corps pour une transition idempotente comme `rejoindre`) pour lui épargner un second appel ; le controller envoie la commande **puis** pose la requête de lecture, il ne lit jamais le modèle. `ModelTrait::toArray()` n'est jamais une sortie HTTP.
4. **Erreurs** : toujours `{error:{message}}` où `message` est **un code stable en majuscules** en **français** (`SALLE_PLEINE`, `PAS_TON_TOUR`, `TROP_DE_REQUETES`). Statuts : `400` requête mal formée (`REQUETE_INVALIDE`, aussi route inconnue ou méthode interdite), `404` introuvable, `409` conflit avec l'état courant, `422` règle non respectée, `403` réservé à l'autorisation, `401` non authentifié, `429` plafond de débit avec `Retry-After`, `500` le reste sans détail. Le texte lisible est la responsabilité du front.
5. **Transitions d'état** en `POST …/{action}` (`demarrer`, `rejoindre`, `quitter`, `fermer`). Un use case d'écriture = une commande = un controller. Le joueur vient de l'uuid de `Authorization: Bearer` (ADR 0007), jamais du corps.
6. **Autorisation** : chaque route déclare son niveau (voter propriétaire ou `#[IsGranted]`) ; une ressource d'un autre est `404` quand son existence est sensible. Pas de passe-droit administrateur implicite.
7. **Documentation** : `#[OA\…]` obligatoire sur chaque controller (nelmio/api-doc-bundle). Le contrat complet est **commité** dans `docs/api/openapi.json` ; `make openapi` génère le contrat du code, `make openapi-check` (dans `make quality`, donc en CI) échoue si une opération codée diffère de `docs/api/openapi.json` (comparaison sémantique, `bin/contrat-verifier`) : tout changement d'API se voit dans le diff de la PR, et se négocie avec le front. Les éléments communs (description, schémas, réponses d'erreur, sécurité) sont dans `config/packages/nelmio_api_doc.yaml`, les opérations dans les controllers. `zircote/swagger-php` reste en 6.x tant que nelmio n'utilise pas les attributs de la 7 (voir JB-004). `make mock` sert le contrat tel quel (Prism) pour développer le front sans le back.
8. **Plafonds de débit** : chaque route d'écriture et chaque route publique a un limiteur (par utilisateur, ou par adresse pour le public, un IPv6 compté par son préfixe /64). Chaque compteur se lit et s'écrit **sous verrou**.
9. **Santé** : `GET /api/v1/health` (sans authentification, sans donnée) sert le contrôle de déploiement.

## Conséquences

- Positives : un contrat lisible par machine ; le front génère ses types ; les changements cassants se voient en revue.
- Négatives : un fichier généré à relire à chaque PR d'API.
- Garde-fou : `make api-doc-validate`, `make api-doc-coverage`, `make openapi-check` ; tests de controller avec doubles de bus (clés JSON, statuts, 401, 403, 404, 422).

## Alternatives écartées

- GraphQL → inutile à cette échelle, outillage en plus.
- Messages d'erreur en français renvoyés par l'API → lie le back à une langue et casse la traduction côté front.
