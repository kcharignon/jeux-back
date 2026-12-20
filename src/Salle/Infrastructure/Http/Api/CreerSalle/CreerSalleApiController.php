<?php

declare(strict_types=1);

namespace App\Salle\Infrastructure\Http\Api\CreerSalle;

use App\Shared\Infrastructure\Http\JoueurAuthentifie;
use App\Salle\Application\Command\CreerSalle\CreerSalleCommand;
use App\Salle\Application\Query\LireSalleCourante\LireSalleCouranteQuery;
use App\Salle\Application\Query\LireSalle\SalleDTO;
use App\Salle\Infrastructure\Http\Api\PseudoFacultatifCorps;
use App\Shared\Application\Bus\CommandBusInterface;
use App\Shared\Application\Bus\QueryBusInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class CreerSalleApiController
{
    public function __construct(private CommandBusInterface $commandes, private QueryBusInterface $requetes)
    {
    }

    #[Route('/api/v1/salles', name: 'api_creer_salle', defaults: ['_limiteur' => 'creation_salle'], methods: ['POST'])]
    #[OA\Post(
        operationId: 'creerSalle',
        summary: 'Creer une salle temporaire',
        description: "Le joueur courant devient l'hote. Il quitte automatiquement la salle ou il etait. Le corps est facultatif : `pseudo` (propre a cette salle) remplace le pseudo du joueur. Le choix du jeu viendra avec les jeux. La salle expire 8 h apres sa creation.",
        security: [['JoueurUuid' => []]],
        requestBody: new OA\RequestBody(required: false, content: new OA\JsonContent(ref: '#/components/schemas/PseudoFacultatifCorps')),
        tags: ['Salle'],
        responses: [
            new OA\Response(
                response: 201,
                description: 'Salle creee.',
                headers: [new OA\Header(header: 'Location', description: 'Adresse de la salle (`/api/v1/salles/{code}`).', schema: new OA\Schema(type: 'string'))],
                content: new OA\JsonContent(ref: '#/components/schemas/Salle'),
            ),
            new OA\Response(response: 400, ref: '#/components/responses/RequeteInvalide'),
            new OA\Response(response: 401, ref: '#/components/responses/NonAuthentifie'),
            new OA\Response(response: 422, ref: '#/components/responses/PseudoInvalide'),
            new OA\Response(response: 429, ref: '#/components/responses/TropDeRequetes'),
            new OA\Response(response: 'default', ref: '#/components/responses/ErreurInattendue'),
        ],
    )]
    public function __invoke(#[CurrentUser] JoueurAuthentifie $joueur, #[MapRequestPayload] ?PseudoFacultatifCorps $corps = null): JsonResponse
    {
        $this->commandes->dispatch(new CreerSalleCommand($joueur->id(), $corps->pseudo ?? $joueur->pseudo()));
        $salle = $this->requetes->ask(new LireSalleCouranteQuery($joueur->id()));
        if (!$salle instanceof SalleDTO) {
            throw new \LogicException('La salle venant d\'etre creee est introuvable.');
        }

        return new JsonResponse($salle, Response::HTTP_CREATED, ['Location' => '/api/v1/salles/'.$salle->code]);
    }
}
