<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Console;

use App\Shared\Infrastructure\Console\PurgerExpiresCommand;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\Spy\PurgeurExpiresSpy;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class PurgerExpiresCommandTest extends TestCase
{
    public function testAppelleChaquePurgeurAvecLInstantPresentEtRendCompte(): void
    {
        // Given deux purgeurs espions
        $salles = new PurgeurExpiresSpy('salles', 3);
        $joueurs = new PurgeurExpiresSpy('joueurs', 0);
        $horloge = new FrozenClock('2026-12-20T12:00:00+00:00');
        $testeur = new CommandTester(new PurgerExpiresCommand([$salles, $joueurs], $horloge));

        // When on lance la commande
        $statut = $testeur->execute([]);

        // Then chacun est appele une fois, a l'instant present, et le compte rendu est lisible
        self::assertSame(0, $statut);
        self::assertSame([$horloge->maintenant()], $salles->instants);
        self::assertSame([$horloge->maintenant()], $joueurs->instants);
        self::assertSame("3 salles expire(s) supprime(s).\n0 joueurs expire(s) supprime(s).\n", $testeur->getDisplay());
    }
}
