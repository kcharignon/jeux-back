<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Http;

use App\Shared\Infrastructure\Http\EcouteurLimiteDebit;
use App\Tests\Helper\Clock\FrozenClock;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;

/** L'ecouteur seul, avec des limiteurs en memoire : qui est compte, qui ne l'est pas. */
final class EcouteurLimiteDebitTest extends TestCase
{
    public function testUneRouteAuthentifieeSansJoueurNEstPasComptee(): void
    {
        // Given un limiteur a 1 requete par minute et une route authentifiee sans jeton (securite non passee)
        $ecouteur = $this->ecouteur(1);

        // When la meme requete arrive trois fois
        for ($i = 0; $i < 3; ++$i) {
            $ecouteur($this->evenement('/api/v1/moi'));
        }

        // Then rien n'est refuse : sans joueur il n'y a pas de cle a compter (la securite repond 401 avant)
        $this->addToAssertionCount(1);
    }

    public function testLaSanteEtLesRoutesInconnuesNeSontJamaisComptees(): void
    {
        $ecouteur = $this->ecouteur(1);

        for ($i = 0; $i < 3; ++$i) {
            $ecouteur($this->evenement('/api/v1/health'));
            $ecouteur($this->evenement('/api/v1/inconnu', route: false));
            $ecouteur($this->evenement('/autre/chemin'));
        }

        $this->addToAssertionCount(1);
    }

    public function testUneRouteParAdresseEstPlafonneeAvecUnRetryAfter(): void
    {
        // Given une route qui compte par adresse, plafonnee a 2 par minute
        $ecouteur = $this->ecouteur(2);
        $ecouteur($this->evenement('/api/v1/joueurs', ['_limiteur' => 'creation_joueur', '_cle' => 'adresse'], '203.0.113.7'));
        $ecouteur($this->evenement('/api/v1/joueurs', ['_limiteur' => 'creation_joueur', '_cle' => 'adresse'], '203.0.113.7'));

        // When une 3e requete arrive de la meme adresse
        try {
            $ecouteur($this->evenement('/api/v1/joueurs', ['_limiteur' => 'creation_joueur', '_cle' => 'adresse'], '203.0.113.7'));
            self::fail('TooManyRequestsHttpException attendue.');
        } catch (TooManyRequestsHttpException $exception) {
            // Then elle est refusee avec un Retry-After d'au moins une seconde
            self::assertGreaterThanOrEqual(1, $exception->getHeaders()['Retry-After'] ?? 0);
        }

        // Et une autre adresse n'est pas touchee
        $ecouteur($this->evenement('/api/v1/joueurs', ['_limiteur' => 'creation_joueur', '_cle' => 'adresse'], '203.0.113.8'));
    }

    private function ecouteur(int $plafond): EcouteurLimiteDebit
    {
        $fabrique = static fn (string $id): RateLimiterFactory => new RateLimiterFactory(
            ['id' => $id, 'policy' => 'sliding_window', 'limit' => $plafond, 'interval' => '1 minute'],
            new InMemoryStorage(),
        );

        return new EcouteurLimiteDebit($fabrique('creation_joueur'), $fabrique('api_authentifie'), $fabrique('creation_salle'), $fabrique('ticket_realtime'), new TokenStorage(), new FrozenClock());
    }

    /** @param array<string, string> $attributs */
    private function evenement(string $chemin, array $attributs = [], string $adresse = '203.0.113.1', bool $route = true): RequestEvent
    {
        $requete = Request::create($chemin, 'GET', server: ['REMOTE_ADDR' => $adresse]);
        if ($route) {
            $requete->attributes->add(['_route' => 'une_route'] + $attributs);
        }
        $noyau = self::createStub(HttpKernelInterface::class);

        return new RequestEvent($noyau, $requete, HttpKernelInterface::MAIN_REQUEST);
    }
}
