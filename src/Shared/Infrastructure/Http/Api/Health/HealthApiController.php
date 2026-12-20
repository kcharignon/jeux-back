<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http\Api\Health;

use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Controle de deploiement (ADR 0006 point 9) : le processus repond. Sans authentification, sans donnee, sans base :
 * si la base est tombee, c'est `GET /api/v1/moi` qui le dira, pas ce controle (JB-010 pourra y ajouter une sonde).
 */
final class HealthApiController
{
    #[Route('/api/v1/health', name: 'api_sante', methods: ['GET'])]
    #[OA\Get(
        operationId: 'sante',
        summary: 'Controle de sante (deploiement)',
        description: 'Sans authentification, sans donnee. Sert au controle de deploiement.',
        security: [],
        tags: ['Sante'],
        responses: [
            new OA\Response(response: 204, description: 'Le service repond.'),
            new OA\Response(response: 'default', ref: '#/components/responses/ErreurInattendue'),
        ],
    )]
    public function __invoke(): Response
    {
        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
