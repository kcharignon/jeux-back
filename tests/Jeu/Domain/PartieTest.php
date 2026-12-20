<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Domain;

use App\Jeu\Domain\Exception\PartieException;
use App\Jeu\Domain\Model\Action;
use App\Jeu\Domain\Model\Partie;
use App\Jeu\Domain\Model\PartieId;
use App\Tests\Helper\Jeu\MiniJeuDeComptage;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class PartieTest extends TestCase
{
    private const MIDI = '2026-12-20T12:00:00+00:00';

    private MiniJeuDeComptage $regles;

    protected function setUp(): void
    {
        $this->regles = new MiniJeuDeComptage();
    }

    public function testLaCreationEcritLesEvenementsDuDebutSousLeNumeroZero(): void
    {
        // When on cree une partie a deux
        $partie = $this->partie();

        // Then rien n'est encore joue, l'echeance du premier tour est posee, et le debut est un evenement du numero 0
        self::assertSame(0, $partie->seq());
        self::assertFalse($partie->estTerminee());
        self::assertSame('2026-12-20T12:00:30+00:00', $partie->echeance()?->format(\DATE_ATOM));
        $evenements = $partie->tirerEvenements();
        self::assertSame([0, 0, 0], array_column($evenements, 'seq'));
        self::assertSame(['secret.recu', 'secret.recu', 'partie.commencee'], array_map(static fn (array $e): string => $e['evenement']->type, $evenements));
        self::assertSame([], $partie->tirerEvenements(), 'La liste est videe : un evenement n\'est ecrit qu\'une fois.');
    }

    public function testLeJournalEstNumeroSansTrouEtGardeLesActionsAcceptees(): void
    {
        // Given une partie a deux
        $partie = $this->partie();

        // When deux joueurs jouent a tour de role
        $partie->appliquer($this->regles, new Action('a1', 'ajouter', 'JOUEUR01', ['valeur' => 2]), new \DateTimeImmutable(self::MIDI));
        $partie->appliquer($this->regles, new Action('a2', 'ajouter', 'JOUEUR02', ['valeur' => 3]), new \DateTimeImmutable(self::MIDI));

        // Then les actions portent 1 puis 2, l'etat avance
        self::assertSame(2, $partie->seq());
        self::assertSame([1, 2], array_column($partie->tirerActions(), 'seq'));
        self::assertSame(5, $partie->etat()['total']);
        self::assertSame('JOUEUR01', $partie->vuePour($this->regles, 'JOUEUR01')['auTourDe']);
    }

    public function testUneActionDUnInconnuEstIllegale(): void
    {
        $partie = $this->partie();

        $this->expectExceptionObject(PartieException::actionIllegale());
        $partie->appliquer($this->regles, new Action('x', 'ajouter', 'INCONNU', ['valeur' => 1]), new \DateTimeImmutable(self::MIDI));
    }

    public function testLaPartieSeTermineEtNAttendPlusLeTemps(): void
    {
        // Given une partie a deux, a 8 puis un joueur qui atteint 10
        $partie = $this->partie();
        $maintenant = new \DateTimeImmutable(self::MIDI);
        foreach ([['JOUEUR01', 3], ['JOUEUR02', 3], ['JOUEUR01', 2], ['JOUEUR02', 2]] as $i => [$joueur, $valeur]) {
            $partie->appliquer($this->regles, new Action('a'.$i, 'ajouter', $joueur, ['valeur' => $valeur]), $maintenant);
        }

        // Then 10 atteints : terminee, sans echeance, classee (le gagnant a les points)
        self::assertTrue($partie->estTerminee());
        self::assertNull($partie->echeance());
        self::assertSame([['joueur' => 'JOUEUR02', 'points' => 10], ['joueur' => 'JOUEUR01', 'points' => 0]], $partie->classement($this->regles));
    }

    public function testDeuxFoisLeMemeJoueurEstRefuse(): void
    {
        $this->expectExceptionObject(PartieException::nombreDeJoueursInvalide());
        Partie::creer(PartieId::depuis(ControlledUuidGenerator::identifiant(1)), $this->regles, ['JOUEUR01', 'JOUEUR01'], 7, new \DateTimeImmutable(self::MIDI));
    }

    public function testUnePartieChargeeContinueOuElleEtait(): void
    {
        // Given une partie jouee, rechargee depuis ses donnees (comme le fait le repository)
        $partie = $this->partie();
        $partie->appliquer($this->regles, new Action('a1', 'ajouter', 'JOUEUR01', ['valeur' => 1]), new \DateTimeImmutable(self::MIDI));
        $rechargee = Partie::charger([
            'id' => $partie->id()->valeur(),
            'jeu' => $partie->jeu(),
            'graine' => $partie->graine(),
            'joueurs' => $partie->joueurs(),
            'creeLe' => $partie->creeLe(),
            'etat' => $partie->etat(),
            'seq' => $partie->seq(),
            'terminee' => $partie->estTerminee(),
            'echeance' => $partie->echeance(),
            'idsAppliques' => ['a1'],
        ]);

        // When la meme action revient, puis la suivante
        $rechargee->appliquer($this->regles, new Action('a1', 'ajouter', 'JOUEUR01', ['valeur' => 1]), new \DateTimeImmutable(self::MIDI));
        $rechargee->appliquer($this->regles, new Action('a2', 'ajouter', 'JOUEUR02', ['valeur' => 1]), new \DateTimeImmutable(self::MIDI));

        // Then la premiere est ignoree, la seconde porte le numero 2
        self::assertSame(2, $rechargee->seq());
        self::assertSame([2], array_column($rechargee->tirerActions(), 'seq'));
    }

    private function partie(): Partie
    {
        return Partie::creer(PartieId::depuis(ControlledUuidGenerator::identifiant(1)), $this->regles, ['JOUEUR01', 'JOUEUR02'], 7, new \DateTimeImmutable(self::MIDI));
    }
}
