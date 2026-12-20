<?php

declare(strict_types=1);

namespace App\Tests\Identite\Domain\Model;

use App\Identite\Domain\Model\Joueur;
use App\Identite\Domain\Model\JoueurId;
use App\Identite\Domain\Model\Pseudo;
use App\Tests\Helper\Builder\JoueurBuilder;
use PHPUnit\Framework\TestCase;

final class JoueurTest extends TestCase
{
    public function testUnJoueurCreeVitHuitHeures(): void
    {
        // Given un joueur cree a midi
        $maintenant = new \DateTimeImmutable('2026-12-20T12:00:00+00:00');

        // When on le cree
        $joueur = Joueur::creer(JoueurId::depuis('018f0000-0000-7000-8000-000000000001'), Pseudo::depuis('Lea'), $maintenant);

        // Then il expire a 20 h, et pas avant
        self::assertSame('2026-12-20T20:00:00+00:00', $joueur->expireLe()->format(\DATE_ATOM));
        self::assertEquals($maintenant, $joueur->creeLe());
        self::assertFalse($joueur->estExpire(new \DateTimeImmutable('2026-12-20T19:59:59+00:00')));
        self::assertTrue($joueur->estExpire(new \DateTimeImmutable('2026-12-20T20:00:00+00:00')));
    }

    public function testIlEstProlongeDeHuitHeuresQuandIlResteMoinsDeQuatre(): void
    {
        // Given un joueur qui expire a 20 h
        $joueur = JoueurBuilder::unJoueur()->creeLe('2026-12-20T12:00:00+00:00')->build();

        // When une requete arrive a 16 h 30 (il reste 3 h 30)
        $change = $joueur->prolonger(new \DateTimeImmutable('2026-12-20T16:30:00+00:00'));

        // Then il expire maintenant a 00 h 30 le lendemain
        self::assertTrue($change);
        self::assertSame('2026-12-21T00:30:00+00:00', $joueur->expireLe()->format(\DATE_ATOM));
    }

    public function testIlNEstPasProlongeTantQuIlResteQuatreHeuresOuPlus(): void
    {
        // Given un joueur qui expire a 20 h
        $joueur = JoueurBuilder::unJoueur()->creeLe('2026-12-20T12:00:00+00:00')->build();

        // When une requete arrive a 16 h pile (il reste exactement 4 h) puis a 12 h 30
        $aSeuil = $joueur->prolonger(new \DateTimeImmutable('2026-12-20T16:00:00+00:00'));
        $avant = $joueur->prolonger(new \DateTimeImmutable('2026-12-20T12:30:00+00:00'));

        // Then rien ne change : au plus une ecriture toutes les 4 h
        self::assertFalse($aSeuil);
        self::assertFalse($avant);
        self::assertSame('2026-12-20T20:00:00+00:00', $joueur->expireLe()->format(\DATE_ATOM));
    }

    public function testProlongerJusquaRepousseMaisNeRaccourcitJamais(): void
    {
        // Given un joueur qui expire a 20 h
        $joueur = JoueurBuilder::unJoueur()->creeLe('2026-12-20T12:00:00+00:00')->build();

        // When la salle du joueur vit jusqu'a 22 h, puis jusqu'a 18 h
        $plusTard = $joueur->prolongerJusqua(new \DateTimeImmutable('2026-12-20T22:00:00+00:00'));
        $plusTot = $joueur->prolongerJusqua(new \DateTimeImmutable('2026-12-20T18:00:00+00:00'));

        // Then il expire a 22 h : jamais avant la salle, et l'echeance ne recule pas
        self::assertTrue($plusTard);
        self::assertFalse($plusTot);
        self::assertSame('2026-12-20T22:00:00+00:00', $joueur->expireLe()->format(\DATE_ATOM));
    }
    public function testUnJoueurChangeDePseudoEtGardeSaVie(): void
    {
        // Given un joueur « Lea » qui expire a 20 h
        $joueur = JoueurBuilder::unJoueur()->creeLe('2026-12-20T12:00:00+00:00')->build();

        // When il se renomme, puis se « renomme » avec le meme pseudo
        $change = $joueur->renommer(Pseudo::depuis('  Lea la boss '));
        $identique = $joueur->renommer(Pseudo::depuis('Lea la boss'));

        // Then le pseudo est normalise, l'expiration n'a pas bouge, rien n'a change la seconde fois
        self::assertTrue($change);
        self::assertFalse($identique);
        self::assertSame('Lea la boss', $joueur->pseudo()->valeur());
        self::assertSame('2026-12-20T20:00:00+00:00', $joueur->expireLe()->format(\DATE_ATOM));
    }

    public function testChangerLaCasseDeSonPseudoEstUnChangement(): void
    {
        $joueur = JoueurBuilder::unJoueur()->avecPseudo('Lea')->build();

        self::assertTrue($joueur->renommer(Pseudo::depuis('LEA')));
        self::assertSame('LEA', $joueur->pseudo()->valeur());
    }

}
