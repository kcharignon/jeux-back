<?php

declare(strict_types=1);

namespace App\Tests\Identite\Application\Command\ProlongerJoueurJusqua;

use App\Identite\Application\Command\ProlongerJoueurJusqua\ProlongerJoueurJusquaCommand;
use App\Identite\Application\Command\ProlongerJoueurJusqua\ProlongerJoueurJusquaHandler;
use App\Tests\Helper\Builder\JoueurBuilder;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryRepository\JoueurInMemoryRepository;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class ProlongerJoueurJusquaHandlerTest extends TestCase
{
    public function testRepousseLeJoueurJusquaLaFinDeSaSalle(): void
    {
        // Given un joueur qui expire a 20 h
        $joueurs = new JoueurInMemoryRepository();
        $joueurs->enregistrer(JoueurBuilder::unJoueur()->creeLe('2026-12-20T12:00:00+00:00')->build());

        // When sa salle, qui vit jusqu'a 23 h, le demande
        (new ProlongerJoueurJusquaHandler($joueurs, new FrozenClock('2026-12-20T12:00:00+00:00')))(
            new ProlongerJoueurJusquaCommand(ControlledUuidGenerator::identifiant(1), new \DateTimeImmutable('2026-12-20T23:00:00+00:00')),
        );

        // Then il expire a 23 h
        self::assertSame('2026-12-20T23:00:00+00:00', $joueurs->lire(ControlledUuidGenerator::identifiant(1))?->expireLe()->format(\DATE_ATOM));
    }

    public function testNeRaccourcitJamaisEtIgnoreUnInconnu(): void
    {
        // Given un joueur qui expire a 20 h
        $joueurs = new JoueurInMemoryRepository();
        $joueurs->enregistrer(JoueurBuilder::unJoueur()->creeLe('2026-12-20T12:00:00+00:00')->build());
        $handler = new ProlongerJoueurJusquaHandler($joueurs, new FrozenClock('2026-12-20T12:00:00+00:00'));

        // When on demande un instant plus tot, et pour un joueur inconnu
        $handler(new ProlongerJoueurJusquaCommand(ControlledUuidGenerator::identifiant(1), new \DateTimeImmutable('2026-12-20T15:00:00+00:00')));
        $handler(new ProlongerJoueurJusquaCommand(ControlledUuidGenerator::identifiant(99), new \DateTimeImmutable('2026-12-20T23:00:00+00:00')));

        // Then rien ne bouge
        self::assertSame(1, $joueurs->nombreDEnregistrements());
    }
}
