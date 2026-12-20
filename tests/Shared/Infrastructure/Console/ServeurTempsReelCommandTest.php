<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Console;

use App\Shared\Infrastructure\Console\ServeurTempsReelCommand;
use App\Shared\Infrastructure\Realtime\GestionnaireDeConnexion;
use App\Shared\Infrastructure\Realtime\RegistreDesConnexions;
use App\Shared\Infrastructure\Realtime\ServeurTempsReel;
use App\Shared\Infrastructure\Realtime\TraiteurDeMessages;
use App\Shared\Infrastructure\Realtime\ValidateurDeMessages;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\Realtime\AuthentificateurEnMemoire;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Contracts\Service\ResetInterface;

use function Amp\async;
use function Amp\delay;

final class ServeurTempsReelCommandTest extends TestCase
{
    private function serveur(): ServeurTempsReel
    {
        $validateur = new ValidateurDeMessages(__DIR__.'/../../../../docs/realtime/schemas');
        $auth = new AuthentificateurEnMemoire();
        $registre = new RegistreDesConnexions();
        $logger = new NullLogger();
        $traiteur = new TraiteurDeMessages($validateur, $auth, [], new class implements ResetInterface {
            public function reset(): void
            {
            }
        }, $logger);

        return new ServeurTempsReel(new GestionnaireDeConnexion($validateur, $auth, $traiteur, $registre, $logger, new FrozenClock()), $registre, [], $logger);
    }

    public function testUnPortInvalideEstRefuse(): void
    {
        $testeur = new CommandTester(new ServeurTempsReelCommand($this->serveur(), ['http://localhost']));

        $statut = $testeur->execute(['--port' => '99999']);

        self::assertSame(Command::INVALID, $statut);
        self::assertStringContainsString('Port ou adresse invalide', $testeur->getDisplay());
    }

    public function testLaCommandeDemarreLeServeurEtNeRendLaMainQuAuSignalDArret(): void
    {
        // Given la commande lancee sur un port libre (0 : choisi par le systeme)
        $serveur = $this->serveur();
        $testeur = new CommandTester(new ServeurTempsReelCommand($serveur, ['http://localhost']));
        $statut = async(static fn (): int => $testeur->execute(['--hote' => '127.0.0.1', '--port' => '0']));
        delay(0.2);

        // When le serveur recoit l'ordre d'arret
        $serveur->arreter();

        // Then la commande se termine avec succes
        self::assertSame(Command::SUCCESS, $statut->await());
    }
}
