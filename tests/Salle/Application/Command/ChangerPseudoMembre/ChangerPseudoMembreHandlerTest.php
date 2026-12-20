<?php

declare(strict_types=1);

namespace App\Tests\Salle\Application\Command\ChangerPseudoMembre;

use App\Salle\Application\Command\ChangerPseudoMembre\ChangerPseudoMembreCommand;
use App\Salle\Application\Command\ChangerPseudoMembre\ChangerPseudoMembreHandler;
use App\Salle\Domain\Exception\SalleException;
use App\Tests\Helper\Builder\SalleBuilder;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryRepository\SalleInMemoryRepository;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class ChangerPseudoMembreHandlerTest extends TestCase
{
    private SalleInMemoryRepository $salles;
    private FrozenClock $horloge;

    protected function setUp(): void
    {
        $this->salles = new SalleInMemoryRepository();
        $this->horloge = new FrozenClock('2026-12-20T13:00:00+00:00');
    }

    public function testLeMembreEstRenommeDansSaSalleCouranteSansChangerDeRang(): void
    {
        // Given Lea (hote) et Bruno dans une salle
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build());

        // When Bruno change de pseudo
        $this->renommer(2, ' Bruno le grand ');

        // Then il est renomme, a la meme place ; Lea reste hote
        self::assertSame(['Lea', 'Bruno le grand'], $this->salles->pseudos('K7M2QX'));
        self::assertSame('Lea', $this->salles->hote('K7M2QX'));

        // Et le journal le dit, par l'identifiant public de Bruno
        $evenements = $this->salles->evenements('K7M2QX');
        self::assertSame(['membre.renomme'], array_map(static fn ($e): string => $e->type(), $evenements));
        self::assertSame(['membreId' => 'MEMBREAC', 'pseudo' => 'Bruno le grand'], $evenements[0]->donnees());
    }

    public function testUnPseudoDejaPrisParUnAutreMembreEstRefuseEtRienNeChange(): void
    {
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build());
        $avant = $this->salles->nombreDEnregistrements();

        try {
            $this->renommer(2, 'lea');
            self::fail('PSEUDO_DEJA_PRIS attendu.');
        } catch (SalleException $exception) {
            self::assertSame('PSEUDO_DEJA_PRIS', $exception->codeErreur());
        }

        self::assertSame(['Lea', 'Bruno'], $this->salles->pseudos('K7M2QX'));
        self::assertSame($avant, $this->salles->nombreDEnregistrements());
        self::assertSame([], $this->salles->evenements('K7M2QX'));
    }

    public function testUnPseudoInvalideEstRefuse(): void
    {
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());

        try {
            $this->renommer(1, 'a');
            self::fail('PSEUDO_INVALIDE attendu.');
        } catch (SalleException $exception) {
            self::assertSame('PSEUDO_INVALIDE', $exception->codeErreur());
        }
        self::assertSame(['Lea'], $this->salles->pseudos('K7M2QX'));
    }

    public function testSansSalleOuAvecUneSalleExpireeIlNYADeRienARenommer(): void
    {
        // Given Lea dans une salle ; Chloe nulle part
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());
        $avant = $this->salles->nombreDEnregistrements();

        // When Chloe se renomme : aucune erreur, rien n'est ecrit
        $this->renommer(3, 'Chloe2');
        self::assertSame($avant, $this->salles->nombreDEnregistrements());

        // Et quand la salle de Lea a expire (9 h plus tard), la renommer n'a plus de sens non plus
        $this->horloge->avancerDe('9 hours');
        $this->renommer(1, 'Lea2');
        self::assertSame(['Lea'], $this->salles->pseudos('K7M2QX'));
    }

    private function renommer(int $joueur, string $pseudo): void
    {
        (new ChangerPseudoMembreHandler($this->salles, $this->horloge))(new ChangerPseudoMembreCommand(ControlledUuidGenerator::identifiant($joueur), $pseudo));
    }
}
