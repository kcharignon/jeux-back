<?php

declare(strict_types=1);

namespace App\Salle\Infrastructure\Http\Api\RejoindreSalle;

use App\Shared\Infrastructure\Http\JoueurAuthentifie;
use App\Salle\Application\Command\RejoindreSalle\RejoindreSalleCommand;
use App\Salle\Application\Query\LireSalle\LireSalleQuery;
use App\Salle\Infrastructure\Http\Api\PseudoFacultatifCorps;
use App\Shared\Application\Bus\CommandBusInterface;
use App\Shared\Application\Bus\QueryBusInterface;
use App\Shared\Domain\Exception\ExceptionMetier;
use App\Shared\Domain\Interface\Clock;
use App\Shared\Infrastructure\Http\CleAdresse;
use OpenApi\Attributes as OA;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final readonly class RejoindreSalleApiController
{
    public function __construct(
        private CommandBusInterface $commandes,
        private QueryBusInterface $requetes,
        #[Autowire(service: 'limiter.code_inconnu')] private RateLimiterFactoryInterface $codesInconnus,
        private Clock $horloge,
    ) {
    }

    #[Route('/api/v1/salles/{code}/rejoindre', name: 'api_rejoindre_salle', methods: ['POST'])]
    #[OA\Post(
        operationId: 'rejoindreSalle',
        summary: "Rejoindre une salle par son code (lien d'invitation) ou y revenir",
        description: "Idempotent. Si le joueur est deja membre de cette salle (rafraichissement, retour apres coupure), la salle est rendue telle quelle, son pseudo dans la salle est conserve (pour le changer : `changerPseudo`) et le `pseudo` eventuellement envoye est ignore. Sinon il est ajoute (avec `pseudo` s'il est donne, sinon le pseudo du joueur), apres avoir quitte automatiquement la salle ou il etait ; si la salle ne peut pas l'accueillir, rien ne change (il reste dans l'ancienne). Le corps est facultatif.",
        security: [['JoueurUuid' => []]],
        requestBody: new OA\RequestBody(required: false, content: new OA\JsonContent(ref: '#/components/schemas/PseudoFacultatifCorps')),
        tags: ['Salle'],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CodeSalle')],
        responses: [
            new OA\Response(response: 200, description: 'Le joueur est dans la salle.', content: new OA\JsonContent(ref: '#/components/schemas/Salle')),
            new OA\Response(response: 400, ref: '#/components/responses/RequeteInvalide'),
            new OA\Response(response: 401, ref: '#/components/responses/NonAuthentifie'),
            new OA\Response(response: 404, ref: '#/components/responses/SalleIntrouvable'),
            new OA\Response(
                response: 409,
                description: "La salle ne peut pas l'accueillir : `SALLE_PLEINE` (8 joueurs) ou `PSEUDO_DEJA_PRIS` (un autre membre a deja ce pseudo, sans tenir compte des majuscules, des accents ni des caracteres invisibles). Action pour `PSEUDO_DEJA_PRIS` : redemander un pseudo puis rappeler `rejoindre` avec `pseudo`.",
                content: new OA\JsonContent(
                    ref: '#/components/schemas/Erreur',
                    examples: [
                        new OA\Examples(example: 'pleine', value: ['error' => ['message' => 'SALLE_PLEINE']]),
                        new OA\Examples(example: 'pseudoPris', value: ['error' => ['message' => 'PSEUDO_DEJA_PRIS']]),
                    ],
                ),
            ),
            new OA\Response(response: 422, ref: '#/components/responses/PseudoInvalide'),
            new OA\Response(response: 429, ref: '#/components/responses/TropDeRequetes'),
            new OA\Response(response: 'default', ref: '#/components/responses/ErreurInattendue'),
        ],
    )]
    public function __invoke(string $code, Request $requete, #[CurrentUser] JoueurAuthentifie $joueur, #[MapRequestPayload] ?PseudoFacultatifCorps $corps = null): JsonResponse
    {
        // Deviner des codes : plafond des essais RATES, par adresse (un joueur qui retombe sur sa salle n'est jamais compte).
        $essais = $this->codesInconnus->create(CleAdresse::depuis($requete->getClientIp()));
        $etat = $essais->consume(0);
        if ($etat->getRemainingTokens() < 1) {
            throw new TooManyRequestsHttpException(max(1, $etat->getRetryAfter()->getTimestamp() - $this->horloge->maintenant()->getTimestamp()));
        }

        try {
            $this->commandes->dispatch(new RejoindreSalleCommand($code, $joueur->id(), $corps->pseudo ?? $joueur->pseudo()));
        } catch (ExceptionMetier $exception) {
            if ('SALLE_INTROUVABLE' === $exception->codeErreur()) {
                $essais->consume();
            }

            throw $exception;
        }

        return new JsonResponse($this->requetes->ask(new LireSalleQuery($code, $joueur->id())));
    }
}
