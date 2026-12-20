<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Http\Api\CreerJoueur;

use App\Identite\Application\Command\CreerJoueur\CreerJoueurCommand;
use App\Identite\Application\Query\LireJoueurCree\LireJoueurCreeQuery;
use App\Shared\Application\Bus\CommandBusInterface;
use App\Shared\Application\Bus\QueryBusInterface;
use App\Shared\Domain\Interface\UuidGenerator;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final readonly class CreerJoueurApiController
{
    public function __construct(
        private CommandBusInterface $commandes,
        private QueryBusInterface $requetes,
        private UuidGenerator $uuid,
    ) {
    }

    #[Route('/api/v1/joueurs', name: 'api_creer_joueur', defaults: ['_limiteur' => 'creation_joueur', '_cle' => 'adresse'], methods: ['POST'])]
    #[OA\Post(
        operationId: 'creerJoueur',
        summary: "Creer un joueur temporaire a partir d'un pseudo",
        description: "Premier passage d'un proche : il choisit un pseudo, le serveur genere son identifiant uuid v7. Le front stocke `id` dans le `localStorage` ; c'est la seule reponse qui le contient. Un pseudo deja pris dans une salle se corrige sur `rejoindreSalle` (champ `pseudo`), sans creer de nouveau joueur.",
        security: [],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/CreerJoueurCorps')),
        tags: ['Joueur'],
        responses: [
            new OA\Response(
                response: 201,
                description: 'Joueur cree.',
                headers: [new OA\Header(header: 'Location', description: 'Adresse de la lecture du joueur courant (`/api/v1/moi`).', schema: new OA\Schema(type: 'string'))],
                content: new OA\JsonContent(ref: '#/components/schemas/JoueurCree'),
            ),
            new OA\Response(response: 400, ref: '#/components/responses/RequeteInvalide'),
            new OA\Response(response: 422, ref: '#/components/responses/PseudoInvalide'),
            new OA\Response(response: 429, ref: '#/components/responses/TropDeRequetes'),
            new OA\Response(response: 'default', ref: '#/components/responses/ErreurInattendue'),
        ],
    )]
    public function __invoke(#[MapRequestPayload] CreerJoueurCorps $corps): JsonResponse
    {
        $id = $this->uuid->generer();
        $this->commandes->dispatch(new CreerJoueurCommand($id, $corps->pseudo));

        return new JsonResponse($this->requetes->ask(new LireJoueurCreeQuery($id)), Response::HTTP_CREATED, ['Location' => '/api/v1/moi']);
    }
}
