<?php

declare(strict_types=1);

namespace App\Tests\Identite\Application\Query\LireJoueurCree;

use App\Identite\Application\Loader\JoueurActifDTO;
use App\Identite\Application\Query\LireJoueurCree\JoueurCreeDTO;
use App\Identite\Application\Query\LireJoueurCree\LireJoueurCreeQuery;
use App\Identite\Application\Query\LireJoueurCree\LireJoueurCreeQueryHandler;
use App\Identite\Domain\Exception\JoueurException;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryLoader\JoueurInMemoryLoader;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class LireJoueurCreeQueryHandlerTest extends TestCase
{
    public function testRendLeJoueurCreeAvecSonExpirationEnTexte(): void
    {
        // Given un loader qui connait le joueur
        $id = ControlledUuidGenerator::identifiant(1);
        $loader = new JoueurInMemoryLoader();
        $loader->programmer(new JoueurActifDTO($id, 'Léa', new \DateTimeImmutable('2026-12-20T20:00:00+00:00')));
        $horloge = new FrozenClock('2026-12-20T12:00:00+00:00');

        // When on lit le joueur cree
        $dto = (new LireJoueurCreeQueryHandler($loader, $horloge))(new LireJoueurCreeQuery($id));

        // Then le DTO porte l'identifiant, le pseudo et l'expiration en texte, et le loader a recu l'instant present
        self::assertEquals(new JoueurCreeDTO($id, 'Léa', '2026-12-20T20:00:00+00:00'), $dto);
        self::assertEquals([[$id, $horloge->maintenant()]], $loader->appels());
    }

    public function testUnJoueurInconnuEstNonAuthentifie(): void
    {
        // Given un loader qui ne connait personne
        $handler = new LireJoueurCreeQueryHandler(new JoueurInMemoryLoader(), new FrozenClock());

        // Then la lecture echoue avec le code NON_AUTHENTIFIE
        try {
            $handler(new LireJoueurCreeQuery(ControlledUuidGenerator::identifiant(1)));
            self::fail('NON_AUTHENTIFIE attendu.');
        } catch (JoueurException $exception) {
            self::assertSame('NON_AUTHENTIFIE', $exception->codeErreur());
        }
    }
}
