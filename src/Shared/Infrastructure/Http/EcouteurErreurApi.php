<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use App\Shared\Domain\Exception\ExceptionMetier;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Toute erreur de `/api/` devient `{"error":{"message":"CODE_STABLE"}}` (ADR 0006 point 4) :
 *
 * - une exception metier rend son code et le statut de ce code ;
 * - une erreur HTTP du noyau (route inconnue, corps illisible, plafond de debit) rend `REQUETE_INVALIDE`,
 *   `NON_AUTHENTIFIE` ou `TROP_DE_REQUETES`, en gardant ses en-tetes (`Retry-After`) ; un corps invalide ou
 *   d'un type inattendu (422, 415 du noyau) devient un 400 : le contrat reserve le 422 aux regles metier (`PSEUDO_INVALIDE`) ;
 * - le reste est une `ERREUR_INTERNE` 500 SANS detail (la cause va au journal, jamais dans la reponse).
 *
 * Le texte lisible est le travail du front.
 */
#[AsEventListener(event: KernelEvents::EXCEPTION)]
final readonly class EcouteurErreurApi
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function __invoke(ExceptionEvent $evenement): void
    {
        if (!str_starts_with($evenement->getRequest()->getPathInfo(), '/api/')) {
            return;
        }

        $exception = $evenement->getThrowable();
        $entetes = [];

        if ($exception instanceof ExceptionMetier) {
            $code = CodeErreur::tryFrom($exception->codeErreur());
            if (null === $code) {
                $this->logger->critical('Code d\'erreur metier absent de CodeErreur.', ['code' => $exception->codeErreur()]);
                $code = CodeErreur::ErreurInterne;
            }
            $statut = $code->statut();
        } elseif ($exception instanceof HttpExceptionInterface) {
            $statut = $exception->getStatusCode();
            $entetes = $exception->getHeaders();
            // Le contrat n'a que 400 pour une requete mal formee : corps invalide (422 du noyau), type de corps inattendu (415)...
            if ($statut >= 400 && $statut < 500 && !in_array($statut, [401, 403, 404, 405, 429], true)) {
                $statut = 400;
            }
            $code = match (true) {
                401 === $statut => CodeErreur::NonAuthentifie,
                429 === $statut => CodeErreur::TropDeRequetes,
                $statut >= 500 => CodeErreur::ErreurInterne,
                default => CodeErreur::RequeteInvalide,
            };
        } else {
            $this->logger->error('Erreur inattendue.', ['exception' => $exception]);
            $code = CodeErreur::ErreurInterne;
            $statut = $code->statut();
        }

        $evenement->setResponse(new JsonResponse(['error' => ['message' => $code->value]], $statut, $entetes));
    }
}
