<?php

declare(strict_types=1);

namespace App\Salle\Infrastructure\Http\Api\QuitterSalle;

use App\Shared\Infrastructure\Http\JoueurAuthentifie;
use App\Salle\Application\Command\QuitterSalle\QuitterSalleCommand;
use App\Shared\Application\Bus\CommandBusInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class QuitterSalleApiController
{
    public function __construct(private CommandBusInterface $commandes)
    {
    }

    #[Route('/api/v1/salles/{code}/quitter', name: 'api_quitter_salle', methods: ['POST'])]
    #[OA\Post(
        operationId: 'quitterSalle',
        summary: 'Quitter une salle',
        description: "Idempotent et sans reproche : toujours 204, que le joueur soit membre ou non, que la salle existe encore ou non. Si l'hote part, le membre arrive le plus tot devient hote. Le dernier a partir supprime la salle.",
        security: [['JoueurUuid' => []]],
        tags: ['Salle'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CodeSalle')],
        responses: [
            new OA\Response(response: 204, description: "Le joueur n'est plus dans la salle."),
            new OA\Response(response: 401, ref: '#/components/responses/NonAuthentifie'),
            new OA\Response(response: 429, ref: '#/components/responses/TropDeRequetes'),
            new OA\Response(response: 'default', ref: '#/components/responses/ErreurInattendue'),
        ],
    )]
    public function __invoke(string $code, #[CurrentUser] JoueurAuthentifie $joueur): Response
    {
        $this->commandes->dispatch(new QuitterSalleCommand($code, $joueur->id()));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
