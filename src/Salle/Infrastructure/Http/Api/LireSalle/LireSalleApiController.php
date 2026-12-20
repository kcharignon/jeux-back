<?php

declare(strict_types=1);

namespace App\Salle\Infrastructure\Http\Api\LireSalle;

use App\Shared\Infrastructure\Http\JoueurAuthentifie;
use App\Salle\Application\Query\LireSalle\LireSalleQuery;
use App\Shared\Application\Bus\QueryBusInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class LireSalleApiController
{
    public function __construct(private QueryBusInterface $requetes)
    {
    }

    #[Route('/api/v1/salles/{code}', name: 'api_lire_salle', methods: ['GET'])]
    #[OA\Get(
        operationId: 'lireSalle',
        summary: 'Lire une salle dont on est membre',
        description: "Reserve aux membres. Les autres joueurs sont designes par leur seul pseudo : aucun identifiant n'est rendu.",
        security: [['JoueurUuid' => []]],
        tags: ['Salle'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CodeSalle')],
        responses: [
            new OA\Response(response: 200, description: 'La salle.', content: new OA\JsonContent(ref: '#/components/schemas/Salle')),
            new OA\Response(response: 401, ref: '#/components/responses/NonAuthentifie'),
            new OA\Response(
                response: 403,
                description: "La salle existe mais le joueur n'en est pas membre : `PAS_DANS_LA_SALLE`. Action possible : la rejoindre.",
                content: new OA\JsonContent(ref: '#/components/schemas/Erreur', example: ['error' => ['message' => 'PAS_DANS_LA_SALLE']]),
            ),
            new OA\Response(response: 404, ref: '#/components/responses/SalleIntrouvable'),
            new OA\Response(response: 429, ref: '#/components/responses/TropDeRequetes'),
            new OA\Response(response: 'default', ref: '#/components/responses/ErreurInattendue'),
        ],
    )]
    public function __invoke(string $code, #[CurrentUser] JoueurAuthentifie $joueur): JsonResponse
    {
        return new JsonResponse($this->requetes->ask(new LireSalleQuery($code, $joueur->id())));
    }
}
