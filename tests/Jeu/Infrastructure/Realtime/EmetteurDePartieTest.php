<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Infrastructure\Realtime;

use App\Jeu\Application\Query\LirePartie\EvenementPartieDTO;
use App\Jeu\Application\Query\LirePartie\PartieDTO;
use App\Jeu\Infrastructure\Realtime\EmetteurDePartie;
use App\Tests\Helper\Clock\FrozenClock;
use PHPUnit\Framework\TestCase;

final class EmetteurDePartieTest extends TestCase
{
    private EmetteurDePartie $emetteur;

    protected function setUp(): void
    {
        $this->emetteur = new EmetteurDePartie(new FrozenClock('2026-12-20T12:00:00.250+00:00'));
    }

    /** @param list<array<string, mixed>> $dessin */
    private function partie(array $dessin): PartieDTO
    {
        return new PartieDTO('P1', 'dessine-des-mots', 7, false, ['phase' => 'dessin', 'dessin' => $dessin], []);
    }

    public function testLInstantaneRetireLeDessinMaisEnDonneLeNombreEtPorteLHeureDuServeurALaMilliseconde(): void
    {
        $message = $this->emetteur->snapshot($this->partie([['op' => 'annuler'], ['op' => 'annuler'], ['op' => 'annuler']]));

        self::assertSame('game.snapshot', $message->type);
        self::assertSame(['partieId' => 'P1', 'jeu' => 'dessine-des-mots', 'seq' => 7, 'heureServeurMs' => 1797768000250, 'vue' => ['phase' => 'dessin', 'dessinCompte' => 3]], $message->payload);
    }

    public function testUnInstantaneSansVueEstUneErreurDeProgrammation(): void
    {
        $this->expectException(\LogicException::class);
        $this->emetteur->snapshot(new PartieDTO('P1', 'dessine-des-mots', 7, false, null, []));
    }

    public function testLeDessinSeDecoupeEnMorceauxNumerotesSousLaTailleDUneTrame(): void
    {
        // Given 30 traits de 500 points (environ 5 Kio chacun) : trois par morceau au plus
        $trait = static fn (int $id): array => ['op' => 'trait', 'id' => $id, 'couleur' => 1, 'epaisseur' => 0, 'points' => array_fill(0, 500, [100, 100]), 'fin' => true];
        $actions = array_map($trait, range(1, 30));

        $morceaux = $this->emetteur->dessin($this->partie($actions));

        // Then plusieurs morceaux dans l'ordre, chacun sous 16 Kio, qui se raccordent, et qui contiennent tout
        self::assertGreaterThan(5, count($morceaux));
        $attendu = 0;
        foreach ($morceaux as $morceau) {
            self::assertSame('game.dessin', $morceau->type);
            self::assertLessThan(16 * 1024, strlen($morceau->versJson()));
            self::assertSame($attendu, $morceau->payload['depuis']);
            self::assertIsArray($morceau->payload['actions']);
            $attendu += count($morceau->payload['actions']);
        }
        self::assertSame(30, $attendu);
    }

    public function testSansDessinPasDeMorceauEtUnSeulPourQuelquesActions(): void
    {
        self::assertSame([], $this->emetteur->dessin($this->partie([])));

        $morceaux = $this->emetteur->dessin($this->partie([['op' => 'annuler'], ['op' => 'remplir', 'x' => 1, 'y' => 1, 'couleur' => 2]]));
        self::assertCount(1, $morceaux);
        self::assertSame(0, $morceaux[0]->payload['depuis']);
    }

    public function testUnEvenementPorteLeSeqDeSonActionEtUnAccuseSonIdentifiant(): void
    {
        $evenement = $this->emetteur->evenement('P1', new EvenementPartieDTO(5, 'joueur.a_trouve', ['joueur' => 'MEMBREAC']));
        self::assertSame(['game.event', 5, ['partieId' => 'P1', 'nom' => 'joueur.a_trouve', 'donnees' => ['joueur' => 'MEMBREAC']]], [$evenement->type, $evenement->seq, $evenement->payload]);

        self::assertSame(['a1', ['seq' => 5]], [$this->emetteur->accuse('a1', 5)->id, $this->emetteur->accuse('a1', 5)->payload]);
        self::assertSame([], $this->emetteur->accuse('a1')->payload);
    }
}
