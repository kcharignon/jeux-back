<!-- Description concise, en français, du même ton qu'un message de commit. -->

## Quoi
- <ce qui change, en 3 à 5 puces ; une puce = une idée>

## Vérifié
- `make test` : <N tests>, `make quality` : <vert>
- `make deploy-smoke` : <vert, ou « sans changement dans deploy/, le Dockerfile ou l'entrypoint »>
- <mesure utile : requêtes SQL avant/après, mémoire du processus temps réel, couverture…>

## À relire
- <décision d'architecture, risque, contrat modifié (OpenAPI, protocole), bug noté hors périmètre ; « rien » sinon>
