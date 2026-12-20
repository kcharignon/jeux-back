<?php

declare(strict_types=1);

namespace App\Tests\Identite\Application\Command\ChangerPseudo;

use App\Identite\Application\Command\ChangerPseudo\ChangerPseudoCommand;
use App\Identite\Application\Command\ChangerPseudo\ChangerPseudoHandler;
use App\Identite\Domain\Exception\JoueurException;
use App\Tests\Helper\Builder\JoueurBuilder;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryRepository\JoueurInMemoryRepository;
use App\Tests\Helper\Spy\PseudoDansSalleSpy;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class ChangerPseudoHandlerTest extends TestCase
{
    private JoueurInMemoryRepository $joueurs;
    private PseudoDansSalleSpy $salle;
    private FrozenClock $horloge;

    protected function setUp(): void
    {
        $this->joueurs = new JoueurInMemoryRepository();
        $this->joueurs->enregistrer(JoueurBuilder::unJoueur()->avecPseudo('Lea')->creeLe('2026-12-20T12:00:00+00:00')->build());
        $this->salle = new PseudoDansSalleSpy();
        $this->horloge = new FrozenClock('2026-12-20T13:00:00+00:00');
    }

    public function testLeJoueurEtSaSalleReprennentLeNouveauPseudoNormalise(): void
    {
        // When Lea change de pseudo (espaces autour)
        $this->handler()(new ChangerPseudoCommand(ControlledUuidGenerator::identifiant(1), '  Lea la boss '));

        // Then son identite porte le pseudo normalise, et la salle a ete priee de le reprendre, avec la meme valeur
        self::assertSame('Lea la boss', $this->joueurs->lire(ControlledUuidGenerator::identifiant(1))?->pseudo()->valeur());
        self::assertSame([[ControlledUuidGenerator::identifiant(1), 'Lea la boss']], $this->salle->appels());
    }

    public function testSiLaSalleRefuseLeJoueurNEstPasRenomme(): void
    {
        // Given une salle ou un autre membre a deja ce pseudo
        $this->salle->refuser(new \DomainException('PSEUDO_DEJA_PRIS'));
        $avant = $this->joueurs->nombreDEnregistrements();

        // When Lea tente ce pseudo
        try {
            $this->handler()(new ChangerPseudoCommand(ControlledUuidGenerator::identifiant(1), 'Bruno'));
            self::fail('Le refus de la salle devait remonter.');
        } catch (\DomainException $exception) {
            self::assertSame('PSEUDO_DEJA_PRIS', $exception->getMessage());
        }

        // Then son pseudo est inchange, rien n'a ete ecrit
        self::assertSame('Lea', $this->joueurs->lire(ControlledUuidGenerator::identifiant(1))?->pseudo()->valeur());
        self::assertSame($avant, $this->joueurs->nombreDEnregistrements());
    }

    public function testUnPseudoInvalideNeToucheNiLeJoueurNiLaSalle(): void
    {
        foreach ([null, '', 'a', str_repeat('a', 21), "Le\u{200B}a"] as $invalide) {
            try {
                $this->handler()(new ChangerPseudoCommand(ControlledUuidGenerator::identifiant(1), $invalide));
                self::fail('PSEUDO_INVALIDE attendu.');
            } catch (JoueurException $exception) {
                self::assertSame('PSEUDO_INVALIDE', $exception->codeErreur());
            }
        }

        self::assertSame([], $this->salle->appels());
        self::assertSame('Lea', $this->joueurs->lire(ControlledUuidGenerator::identifiant(1))?->pseudo()->valeur());
    }

    public function testUnJoueurInconnuOuExpireEstNonAuthentifie(): void
    {
        // Given un joueur expire (9 h plus tard)
        $this->horloge->avancerDe('8 hours');

        try {
            $this->handler()(new ChangerPseudoCommand(ControlledUuidGenerator::identifiant(1), 'Nouveau'));
            self::fail('NON_AUTHENTIFIE attendu.');
        } catch (JoueurException $exception) {
            self::assertSame('NON_AUTHENTIFIE', $exception->codeErreur());
        }
    }

    public function testRepeterLeMemeChangementNEcritRienDePlus(): void
    {
        $this->handler()(new ChangerPseudoCommand(ControlledUuidGenerator::identifiant(1), 'Zoe'));
        $apres = $this->joueurs->nombreDEnregistrements();

        $this->handler()(new ChangerPseudoCommand(ControlledUuidGenerator::identifiant(1), 'Zoe'));

        self::assertSame($apres, $this->joueurs->nombreDEnregistrements());
    }

    private function handler(): ChangerPseudoHandler
    {
        return new ChangerPseudoHandler($this->joueurs, $this->salle, $this->horloge);
    }
}
