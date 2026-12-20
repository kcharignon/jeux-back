<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Http\Api\EmettreTicketRealtime;

use App\Identite\Application\Command\EmettreTicketRealtime\EmettreTicketRealtimeCommand;
use App\Shared\Application\Bus\CommandBusInterface;
use App\Shared\Infrastructure\Http\JoueurAuthentifie;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class EmettreTicketRealtimeApiController
{
    public function __construct(private CommandBusInterface $commandes)
    {
    }

    #[Route('/api/v1/realtime/tickets', name: 'api_emettre_ticket_realtime', defaults: ['_limiteur' => 'ticket_realtime'], methods: ['POST'])]
    #[OA\Post(
        operationId: 'emettreTicketRealtime',
        summary: 'Obtenir un ticket pour ouvrir la connexion temps reel',
        description: "Le navigateur ne peut pas envoyer d'en-tete `Authorization` en ouvrant un WebSocket, et l'uuid du joueur ne doit jamais figurer dans une adresse. Le front demande donc un ticket ici (avec son `Bearer`), puis l'envoie dans le premier message `hello` de la connexion (protocole : `docs/realtime/protocole.md`). Le ticket est SECRET, a usage unique et valable `expireDans` secondes : en demander un nouveau a chaque (re)connexion, sans le garder ni l'afficher. Le serveur n'en conserve que l'empreinte.",
        security: [['JoueurUuid' => []]],
        tags: ['Temps reel'],
        responses: [
            new OA\Response(response: 201, description: 'Ticket emis. Rendu par cette seule reponse.', content: new OA\JsonContent(ref: '#/components/schemas/TicketRealtime')),
            new OA\Response(response: 401, ref: '#/components/responses/NonAuthentifie'),
            new OA\Response(response: 429, ref: '#/components/responses/TropDeRequetes'),
            new OA\Response(response: 'default', ref: '#/components/responses/ErreurInattendue'),
        ],
    )]
    public function __invoke(#[CurrentUser] JoueurAuthentifie $joueur): JsonResponse
    {
        return new JsonResponse($this->commandes->dispatch(new EmettreTicketRealtimeCommand($joueur->id())), Response::HTTP_CREATED);
    }
}
