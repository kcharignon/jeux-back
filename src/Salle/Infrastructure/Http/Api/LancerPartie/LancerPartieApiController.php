<?php

declare(strict_types=1);

namespace App\Salle\Infrastructure\Http\Api\LancerPartie;

use App\Salle\Application\Command\LancerPartie\LancerPartieCommand;
use App\Salle\Application\Query\LireSalle\LireSalleQuery;
use App\Salle\Application\Query\LireSalle\SalleDTO;
use App\Shared\Application\Bus\CommandBusInterface;
use App\Shared\Application\Bus\QueryBusInterface;
use App\Shared\Infrastructure\Http\JoueurAuthentifie;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class LancerPartieApiController
{
    public function __construct(private CommandBusInterface $commandes, private QueryBusInterface $requetes)
    {
    }

    #[Route('/api/v1/salles/{code}/parties', name: 'api_lancer_partie', methods: ['POST'])]
    #[OA\Post(
        operationId: 'lancerPartie',
        summary: 'Lancer une partie dans sa salle (hote seulement)',
        description: "Reserve a l'hote. Les joueurs de la partie sont les membres presents dans la salle a cet instant, dans l'ordre d'arrivee ; qui arrive apres regarde. Rend la salle, dont `partie` est desormais renseignee (`jeu`, `id`) : le front passe a l'ecran du jeu. Tout ou rien : si le jeu refuse, la salle ne change pas.",
        security: [['JoueurUuid' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/LancerPartieCorps')),
        tags: ['Jeu'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CodeSalle')],
        responses: [
            new OA\Response(
                response: 201,
                description: 'La partie est lancee ; la salle a jour.',
                headers: [new OA\Header(header: 'Location', description: 'La salle : `/api/v1/salles/{code}`.', schema: new OA\Schema(type: 'string'))],
                content: new OA\JsonContent(ref: '#/components/schemas/Salle'),
            ),
            new OA\Response(response: 400, ref: '#/components/responses/RequeteInvalide'),
            new OA\Response(response: 401, ref: '#/components/responses/NonAuthentifie'),
            new OA\Response(
                response: 403,
                description: "Le joueur n'est pas dans la salle (`PAS_DANS_LA_SALLE`) ou n'en est pas l'hote (`PAS_HOTE`).",
                content: new OA\JsonContent(
                    ref: '#/components/schemas/Erreur',
                    examples: [
                        new OA\Examples(example: 'pasDansLaSalle', value: ['error' => ['message' => 'PAS_DANS_LA_SALLE']]),
                        new OA\Examples(example: 'pasHote', value: ['error' => ['message' => 'PAS_HOTE']]),
                    ],
                ),
            ),
            new OA\Response(
                response: 404,
                description: "Code de salle inconnu (`SALLE_INTROUVABLE`) ou jeu absent du catalogue (`JEU_INCONNU`).",
                content: new OA\JsonContent(
                    ref: '#/components/schemas/Erreur',
                    examples: [
                        new OA\Examples(example: 'salleIntrouvable', value: ['error' => ['message' => 'SALLE_INTROUVABLE']]),
                        new OA\Examples(example: 'jeuInconnu', value: ['error' => ['message' => 'JEU_INCONNU']]),
                    ],
                ),
            ),
            new OA\Response(
                response: 409,
                description: 'Une partie est deja en cours dans la salle : `PARTIE_EN_COURS`. Rien ne change.',
                content: new OA\JsonContent(ref: '#/components/schemas/Erreur', example: ['error' => ['message' => 'PARTIE_EN_COURS']]),
            ),
            new OA\Response(
                response: 422,
                description: "Le nombre de joueurs de la salle n'est pas celui que le jeu accepte : `NOMBRE_DE_JOUEURS_INVALIDE` (le catalogue donne les bornes).",
                content: new OA\JsonContent(ref: '#/components/schemas/Erreur', example: ['error' => ['message' => 'NOMBRE_DE_JOUEURS_INVALIDE']]),
            ),
            new OA\Response(response: 429, ref: '#/components/responses/TropDeRequetes'),
            new OA\Response(response: 'default', ref: '#/components/responses/ErreurInattendue'),
        ],
    )]
    public function __invoke(string $code, #[CurrentUser] JoueurAuthentifie $joueur, #[MapRequestPayload] LancerPartieCorps $corps): JsonResponse
    {
        $this->commandes->dispatch(new LancerPartieCommand($code, $joueur->id(), $corps->jeu));

        $salle = $this->requetes->ask(new LireSalleQuery($code, $joueur->id()));
        if (!$salle instanceof SalleDTO) {
            throw new \LogicException('La salle venant de lancer une partie est introuvable.');
        }

        return new JsonResponse($salle, Response::HTTP_CREATED, ['Location' => '/api/v1/salles/'.$salle->code]);
    }
}
