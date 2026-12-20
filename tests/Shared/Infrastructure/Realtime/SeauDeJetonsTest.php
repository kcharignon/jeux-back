<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Realtime;

use App\Shared\Infrastructure\Realtime\SeauDeJetons;
use PHPUnit\Framework\TestCase;

final class SeauDeJetonsTest extends TestCase
{
    /** Combien de messages passent parmi `$combien` envoyes d'un coup. */
    private function accepter(SeauDeJetons $seau, int $combien): int
    {
        $acceptes = 0;
        for ($i = 0; $i < $combien; ++$i) {
            $acceptes += $seau->essayer() ? 1 : 0;
        }

        return $acceptes;
    }

    public function testLaRafaleEstPermiePuisRefusee(): void
    {
        // Given un seau de 40 jetons (20 par seconde) et une horloge arretee
        $seau = new SeauDeJetons(40, 20.0, static fn (): float => 100.0);

        // When 41 messages arrivent d'un coup
        $acceptes = $this->accepter($seau, 41);

        // Then 40 passent, le 41e est refuse
        self::assertSame(40, $acceptes);
    }

    public function testLeSeauSeRecharge(): void
    {
        // Given un seau vide
        $horloge = new class {
            public float $instant = 100.0;
        };
        $seau = new SeauDeJetons(40, 20.0, static fn (): float => $horloge->instant);
        for ($i = 0; $i < 40; ++$i) {
            $seau->essayer();
        }
        self::assertFalse($seau->essayer());

        // When une demi-seconde passe (10 jetons)
        $horloge->instant += 0.5;
        $acceptes = $this->accepter($seau, 12);

        // Then dix messages passent
        self::assertSame(10, $acceptes);
    }

    public function testLeSeauNeDepassePasSaCapacite(): void
    {
        // Given un seau plein, puis une heure de silence
        $horloge = new class {
            public float $instant = 0.0;
        };
        $seau = new SeauDeJetons(40, 20.0, static fn (): float => $horloge->instant);
        $horloge->instant += 3600.0;

        // When 50 messages arrivent d'un coup
        $acceptes = $this->accepter($seau, 50);

        // Then toujours 40 au plus
        self::assertSame(40, $acceptes);
    }
}
