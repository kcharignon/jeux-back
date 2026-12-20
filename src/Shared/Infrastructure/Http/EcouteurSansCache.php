<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Aucune reponse de `/api/v1` ne se met en cache (un navigateur ou un relais ne doit pas garder l'etat d'une salle
 * ni la reponse d'un autre joueur), sauf `health` (ADR 0007 point 9).
 */
#[AsEventListener(event: KernelEvents::RESPONSE)]
final readonly class EcouteurSansCache
{
    public function __invoke(ResponseEvent $evenement): void
    {
        $chemin = $evenement->getRequest()->getPathInfo();
        if (str_starts_with($chemin, '/api/v1/') && '/api/v1/health' !== $chemin) {
            $evenement->getResponse()->headers->set('Cache-Control', 'no-store');
        }
    }
}
