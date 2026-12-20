<?php

declare(strict_types=1);

namespace App\Tests\Identite\Application\Query\AuthentifierJoueur;

use App\Identite\Application\Loader\JoueurActifDTO;
use App\Identite\Application\Query\AuthentifierJoueur\AuthentifierJoueurQuery;
use App\Identite\Application\Query\AuthentifierJoueur\AuthentifierJoueurQueryHandler;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryLoader\JoueurInMemoryLoader;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class AuthentifierJoueurQueryHandlerTest extends TestCase
{
    public function testUnJoueurFraisEstAuthentifieSansProlongation(): void
    {
        // Given un joueur qui expire dans 8 h
        $id = ControlledUuidGenerator::identifiant(1);
        $loader = new JoueurInMemoryLoader();
        $loader->programmer(new JoueurActifDTO($id, 'Léa', new \DateTimeImmutable('2026-12-20T20:00:00+00:00')));

        // When on l'authentifie a midi
        $dto = (new AuthentifierJoueurQueryHandler($loader, new FrozenClock('2026-12-20T12:00:00+00:00')))(new AuthentifierJoueurQuery($id));

        // Then il est reconnu et il n'a pas besoin d'etre prolonge
        self::assertSame($id, $dto?->id);
        self::assertSame('Léa', $dto->pseudo);
        self::assertFalse($dto->aProlonger);
    }

    public function testUnJoueurPresDeSaFinDoitEtreProlonge(): void
    {
        // Given un joueur qui expire dans 3 h 59
        $id = ControlledUuidGenerator::identifiant(1);
        $loader = new JoueurInMemoryLoader();
        $loader->programmer(new JoueurActifDTO($id, 'Léa', new \DateTimeImmutable('2026-12-20T15:59:00+00:00')));

        // When on l'authentifie a midi
        $dto = (new AuthentifierJoueurQueryHandler($loader, new FrozenClock('2026-12-20T12:00:00+00:00')))(new AuthentifierJoueurQuery($id));

        // Then la prolongation est demandee
        self::assertTrue($dto?->aProlonger);
    }

    public function testUnInconnuOuUnExpireDonneNull(): void
    {
        // Given un loader qui ne rend rien (inconnu ou expire : meme resultat)
        $handler = new AuthentifierJoueurQueryHandler(new JoueurInMemoryLoader(), new FrozenClock());

        // Then null
        self::assertNull($handler(new AuthentifierJoueurQuery(ControlledUuidGenerator::identifiant(1))));
    }
}
