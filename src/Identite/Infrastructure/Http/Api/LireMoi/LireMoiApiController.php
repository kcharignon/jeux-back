<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Http\Api\LireMoi;

use App\Identite\Application\Query\LireMoi\LireMoiQuery;
use App\Identite\Infrastructure\Http\Security\JoueurAuthentifie;
use App\Shared\Application\Bus\QueryBusInterface;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class LireMoiApiController
{
    public function __construct(private QueryBusInterface $requetes)
    {
    }

    #[Route('/api/v1/moi', name: 'api_lire_moi', methods: ['GET'])]
    #[OA\Get(
        operationId: 'lireMoi',
        summary: 'Retrouver son pseudo et sa salle apres un rafraichissement',
        description: "Rend le pseudo du joueur designe par l'uuid et la salle ou il se trouve (`salleCourante`, complete, ou null) : un seul appel suffit au front pour savoir ou envoyer le joueur. `salleCourante` vaut null des que la salle a expire ou a ete supprimee. Ne modifie rien (la prolongation de la duree de vie est faite par l'authentification, pas par cette lecture). Ne rend ni l'uuid ni la date d'expiration du joueur.",
        security: [['JoueurUuid' => []]],
        tags: ['Joueur'],
        responses: [
            new OA\Response(response: 200, description: 'Le joueur courant.', content: new OA\JsonContent(ref: '#/components/schemas/Moi')),
            new OA\Response(response: 401, ref: '#/components/responses/NonAuthentifie'),
            new OA\Response(response: 429, ref: '#/components/responses/TropDeRequetes'),
            new OA\Response(response: 'default', ref: '#/components/responses/ErreurInattendue'),
        ],
    )]
    public function __invoke(#[CurrentUser] JoueurAuthentifie $joueur): JsonResponse
    {
        return new JsonResponse($this->requetes->ask(new LireMoiQuery($joueur->id())));
    }
}
