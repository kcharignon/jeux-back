<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use App\Shared\Domain\Interface\Clock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Plafonds de debit (ADR 0007 point 9). Apres l'authentification (priorite 0 < 8) pour compter par joueur.
 *
 * - une route choisit son limiteur par `defaults: ['_limiteur' => 'nom', '_cle' => 'adresse']` (cle `joueur` par defaut) ;
 * - sans `_limiteur`, une route authentifiee a le limiteur `api_authentifie` (60 par minute par joueur) ;
 * - `health` n'est pas limitee ; une requete sans route connue n'est pas comptee ici (le 404 ou le 401 repond avant).
 * Un compteur se lit et s'ecrit sous verrou (`lock_factory` du limiteur) : deux requetes simultanees ne lisent pas la meme valeur.
 * Refus : `429` avec `Retry-After` (traduit en `TROP_DE_REQUETES` par `EcouteurErreurApi`).
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 0)]
final readonly class EcouteurLimiteDebit
{
    /** @var array<string, RateLimiterFactoryInterface> */
    private array $limiteurs;

    public function __construct(
        #[Autowire(service: 'limiter.creation_joueur')] RateLimiterFactoryInterface $creationJoueur,
        #[Autowire(service: 'limiter.api_authentifie')] RateLimiterFactoryInterface $apiAuthentifie,
        #[Autowire(service: 'limiter.creation_salle')] RateLimiterFactoryInterface $creationSalle,
        #[Autowire(service: 'limiter.ticket_realtime')] RateLimiterFactoryInterface $ticketRealtime,
        private TokenStorageInterface $jetons,
        private Clock $horloge,
    ) {
        // Un limiteur de plus : un parametre ici et une entree dans config/packages/rate_limiter.yaml.
        $this->limiteurs = ['creation_joueur' => $creationJoueur, 'api_authentifie' => $apiAuthentifie, 'creation_salle' => $creationSalle, 'ticket_realtime' => $ticketRealtime];
    }

    public function __invoke(RequestEvent $evenement): void
    {
        $requete = $evenement->getRequest();
        $chemin = $requete->getPathInfo();
        if (!$evenement->isMainRequest() || !str_starts_with($chemin, '/api/v1/') || '/api/v1/health' === $chemin || !$requete->attributes->has('_route')) {
            return;
        }

        $nom = $requete->attributes->get('_limiteur');
        $nom = is_string($nom) ? $nom : 'api_authentifie';
        $cle = 'adresse' === $requete->attributes->get('_cle')
            ? CleAdresse::depuis($requete->getClientIp())
            : $this->jetons->getToken()?->getUserIdentifier();
        $limiteur = $this->limiteurs[$nom] ?? null;
        if (null === $cle || null === $limiteur) {
            return;
        }

        $limite = $limiteur->create($cle)->consume();
        if (!$limite->isAccepted()) {
            throw new TooManyRequestsHttpException(max(1, $limite->getRetryAfter()->getTimestamp() - $this->horloge->maintenant()->getTimestamp()));
        }
    }
}
