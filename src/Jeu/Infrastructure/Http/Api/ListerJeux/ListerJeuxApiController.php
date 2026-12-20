<?php

declare(strict_types=1);

namespace App\Jeu\Infrastructure\Http\Api\ListerJeux;

use App\Jeu\Application\Query\ListerJeux\ListerJeuxQuery;
use App\Shared\Application\Bus\QueryBusInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final readonly class ListerJeuxApiController
{
    public function __construct(private QueryBusInterface $requetes)
    {
    }

    #[Route('/api/v1/jeux', name: 'api_lister_jeux', methods: ['GET'])]
    #[OA\Get(
        operationId: 'listerJeux',
        summary: 'Lister les jeux auxquels on peut jouer',
        description: "Le catalogue du serveur : l'hote en choisit un pour lancer une partie dans sa salle. Un jeu n'a que son identifiant stable, son nom et ses bornes de joueurs.",
        security: [['JoueurUuid' => []]],
        tags: ['Jeu'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Les jeux, dans un ordre stable.',
                content: new OA\JsonContent(
                    required: ['member', 'totalItems'],
                    properties: [
                        new OA\Property(property: 'member', type: 'array', items: new OA\Items(ref: '#/components/schemas/Jeu')),
                        new OA\Property(property: 'totalItems', type: 'integer', example: 1),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/NonAuthentifie'),
            new OA\Response(response: 429, ref: '#/components/responses/TropDeRequetes'),
            new OA\Response(response: 'default', ref: '#/components/responses/ErreurInattendue'),
        ],
    )]
    public function __invoke(): JsonResponse
    {
        return new JsonResponse($this->requetes->ask(new ListerJeuxQuery()));
    }
}
