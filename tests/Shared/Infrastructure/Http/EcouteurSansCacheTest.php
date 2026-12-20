<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Http;

use App\Shared\Infrastructure\Http\EcouteurSansCache;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class EcouteurSansCacheTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function adresses(): iterable
    {
        yield 'lecture du joueur' => ['/api/v1/moi', true];
        yield 'salle' => ['/api/v1/salles/K7M2QX', true];
        yield 'erreur de route inconnue' => ['/api/v1/inconnu', true];
        yield 'controle de sante' => ['/api/v1/health', false];
        yield 'hors de l\'API' => ['/autre', false];
    }

    #[DataProvider('adresses')]
    public function testToutesLesReponsesDeLApiSontSansCacheSaufLaSante(string $chemin, bool $sansCache): void
    {
        // Given une reponse quelconque
        $evenement = new ResponseEvent(self::createStub(HttpKernelInterface::class), Request::create($chemin), HttpKernelInterface::MAIN_REQUEST, new Response());

        // When l'ecouteur passe
        (new EcouteurSansCache())($evenement);

        // Then no-store est pose, ou non, selon l'adresse
        self::assertSame($sansCache, str_contains((string) $evenement->getResponse()->headers->get('Cache-Control'), 'no-store'));
    }
}
