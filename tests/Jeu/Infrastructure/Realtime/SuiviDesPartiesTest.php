<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Infrastructure\Realtime;

use App\Jeu\Infrastructure\Realtime\SuiviDesParties;
use App\Tests\Helper\Realtime\ConnexionEnregistree;
use PHPUnit\Framework\TestCase;

final class SuiviDesPartiesTest extends TestCase
{
    public function testQuiSuitQuoiEtOublierLesParties(): void
    {
        $suivi = new SuiviDesParties();
        $lea = new ConnexionEnregistree(1, 'uuid-lea');
        $bruno = new ConnexionEnregistree(2, 'uuid-bruno');

        $suivi->suivre('P1', $lea, 'LEAAAAAA', 3);
        $suivi->suivre('P1', $bruno, 'BRUNOAAA', 3);
        $suivi->suivre('P2', $lea, 'LEAAAAAA', 0);

        self::assertSame(['P1', 'P2'], $suivi->parties());
        self::assertCount(2, $suivi->abonnes('P1'));
        self::assertSame('BRUNOAAA', $suivi->abonne('P1', 2)?->membreId);
        self::assertNull($suivi->abonne('P1', 9));
        self::assertSame([], $suivi->abonnes('inconnue'));

        // Arreter une connexion d'une partie, puis toutes les parties d'une connexion ; une partie vide est oubliee
        self::assertTrue($suivi->arreter('P1', 1));
        self::assertFalse($suivi->arreter('P1', 1));
        $suivi->arreterToutes(2);
        self::assertSame(['P2'], $suivi->parties());
        $suivi->oublier('P2');
        self::assertSame([], $suivi->parties());
    }
}
