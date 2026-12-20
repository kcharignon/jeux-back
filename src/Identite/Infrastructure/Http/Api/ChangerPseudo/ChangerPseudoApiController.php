<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Http\Api\ChangerPseudo;

use App\Identite\Application\Command\ChangerPseudo\ChangerPseudoCommand;
use App\Identite\Application\Query\LireMoi\LireMoiQuery;
use App\Shared\Application\Bus\CommandBusInterface;
use App\Shared\Application\Bus\QueryBusInterface;
use App\Shared\Infrastructure\Http\JoueurAuthentifie;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class ChangerPseudoApiController
{
    public function __construct(private CommandBusInterface $commandes, private QueryBusInterface $requetes)
    {
    }

    #[Route('/api/v1/moi/pseudo', name: 'api_changer_pseudo', methods: ['PUT'])]
    #[OA\Put(
        operationId: 'changerPseudo',
        summary: 'Changer son pseudo, meme apres avoir rejoint une salle',
        description: "Le nouveau pseudo remplace celui du joueur (il servira pour les prochaines salles) ET celui qu'il porte dans sa salle courante, s'il en a une, en un seul geste : tout ou rien. Si un autre membre de sa salle porte deja ce pseudo (casse, accents et caracteres invisibles ignores), `PSEUDO_DEJA_PRIS` et rien ne change. Choisir une ecriture proche du sien (`lea` pour `Lea`) est permis. Rend le joueur courant a jour (comme `lireMoi`).",
        security: [['JoueurUuid' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/ChangerPseudoCorps')),
        tags: ['Joueur'],
        responses: [
            new OA\Response(response: 200, description: 'Le joueur courant, avec son nouveau pseudo.', content: new OA\JsonContent(ref: '#/components/schemas/Moi')),
            new OA\Response(response: 400, ref: '#/components/responses/RequeteInvalide'),
            new OA\Response(response: 401, ref: '#/components/responses/NonAuthentifie'),
            new OA\Response(
                response: 409,
                description: "Un autre membre de la salle du joueur porte deja ce pseudo : `PSEUDO_DEJA_PRIS`. Rien n'a change ; action possible : en proposer un autre.",
                content: new OA\JsonContent(ref: '#/components/schemas/Erreur', example: ['error' => ['message' => 'PSEUDO_DEJA_PRIS']]),
            ),
            new OA\Response(response: 422, ref: '#/components/responses/PseudoInvalide'),
            new OA\Response(response: 429, ref: '#/components/responses/TropDeRequetes'),
            new OA\Response(response: 'default', ref: '#/components/responses/ErreurInattendue'),
        ],
    )]
    public function __invoke(#[CurrentUser] JoueurAuthentifie $joueur, #[MapRequestPayload] ChangerPseudoCorps $corps): JsonResponse
    {
        $this->commandes->dispatch(new ChangerPseudoCommand($joueur->id(), $corps->pseudo));

        return new JsonResponse($this->requetes->ask(new LireMoiQuery($joueur->id())));
    }
}
