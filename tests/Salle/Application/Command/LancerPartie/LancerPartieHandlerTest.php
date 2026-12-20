<?php

declare(strict_types=1);

namespace App\Tests\Salle\Application\Command\LancerPartie;

use App\Jeu\Domain\Exception\PartieException;
use App\Salle\Application\Command\LancerPartie\LancerPartieCommand;
use App\Salle\Application\Command\LancerPartie\LancerPartieHandler;
use App\Salle\Domain\Event\PartieLancee;
use App\Salle\Domain\Exception\SalleException;
use App\Tests\Helper\Builder\SalleBuilder;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryRepository\SalleInMemoryRepository;
use App\Tests\Helper\Jeu\LancementDePartieEspion;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class LancerPartieHandlerTest extends TestCase
{
    private SalleInMemoryRepository $salles;
    private LancementDePartieEspion $parties;
    private LancerPartieHandler $handler;

    protected function setUp(): void
    {
        $this->salles = new SalleInMemoryRepository();
        $this->parties = new LancementDePartieEspion();
        $this->handler = new LancerPartieHandler(
            $this->salles,
            $this->parties,
            new ControlledUuidGenerator(ControlledUuidGenerator::identifiant(900)),
            new FrozenClock('2026-12-20T13:00:00+00:00'),
        );
    }

    public function testLHoteLanceLaPartieAvecLesMembresDansLOrdreEtLaSalleLaRetient(): void
    {
        // Given une salle de trois joueurs
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->avecMembre(3, 'Chloe')->build());

        // When l'hote lance « dessine-des-mots »
        ($this->handler)(new LancerPartieCommand('k7m2qx', ControlledUuidGenerator::identifiant(1), 'dessine-des-mots'));

        // Then le jeu recoit les trois membres (identifiants publics, dans l'ordre d'arrivee) avec l'identifiant tire
        self::assertSame(
            [['partieId' => ControlledUuidGenerator::identifiant(900), 'jeu' => 'dessine-des-mots', 'membres' => ['MEMBREAB', 'MEMBREAC', 'MEMBREAD']]],
            $this->parties->lancements(),
        );

        // Et la salle garde la partie, et le journal l'annonce
        $partie = $this->salles->lire('K7M2QX')?->partie();
        self::assertSame(['dessine-des-mots', ControlledUuidGenerator::identifiant(900)], [$partie?->jeu, $partie?->id]);
        self::assertEquals([new PartieLancee($partie ?? throw new \LogicException())], array_slice($this->salles->evenements('K7M2QX'), -1));
    }

    public function testUnMembreQuiNEstPasHoteNeLancePas(): void
    {
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build());

        $this->refuse('PAS_HOTE', new LancerPartieCommand('K7M2QX', ControlledUuidGenerator::identifiant(2), 'dessine-des-mots'));
        self::assertNull($this->salles->lire('K7M2QX')?->partie());
    }

    public function testQuiNEstPasDansLaSalleNeLancePas(): void
    {
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->build());

        $this->refuse('PAS_DANS_LA_SALLE', new LancerPartieCommand('K7M2QX', ControlledUuidGenerator::identifiant(7), 'dessine-des-mots'));
    }

    public function testUneSalleInconnueOuUnCodeMalFormeEstIntrouvable(): void
    {
        $this->refuse('SALLE_INTROUVABLE', new LancerPartieCommand('K7M2QX', ControlledUuidGenerator::identifiant(1), 'dessine-des-mots'));
        $this->refuse('SALLE_INTROUVABLE', new LancerPartieCommand('pas un code', ControlledUuidGenerator::identifiant(1), 'dessine-des-mots'));
    }

    public function testUnePartieDejaEnCoursEstRefuseeEtRienNeChange(): void
    {
        // Given une salle qui joue deja
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->avecMembre(2, 'Bruno')->avecPartie('dessine-des-mots', 5)->build());

        // When l'hote en lance une autre
        $this->refuse('PARTIE_EN_COURS', new LancerPartieCommand('K7M2QX', ControlledUuidGenerator::identifiant(1), 'dessine-des-mots'));

        // Then la partie d'origine reste, et le jeu n'a rien recu
        self::assertSame(ControlledUuidGenerator::identifiant(5), $this->salles->lire('K7M2QX')?->partie()?->id);
        self::assertSame([], $this->parties->lancements());
    }

    public function testSiLeJeuRefuseLaSalleNEstPasEcrite(): void
    {
        // Given un jeu qui refuse (un seul joueur)
        $this->salles->enregistrer(SalleBuilder::uneSalle()->avecMembre(1, 'Lea')->build());
        $this->parties->refuser(PartieException::nombreDeJoueursInvalide());
        $avant = $this->salles->nombreDEnregistrements();

        // When l'hote lance la partie
        $this->refuse('NOMBRE_DE_JOUEURS_INVALIDE', new LancerPartieCommand('K7M2QX', ControlledUuidGenerator::identifiant(1), 'dessine-des-mots'));

        // Then la salle n'a pas ete reecrite : pas de partie
        self::assertSame($avant, $this->salles->nombreDEnregistrements());
        self::assertNull($this->salles->lire('K7M2QX')?->partie());
    }

    private function refuse(string $code, LancerPartieCommand $commande): void
    {
        try {
            ($this->handler)($commande);
            self::fail(sprintf('%s attendu.', $code));
        } catch (SalleException|PartieException $refus) {
            self::assertSame($code, $refus->codeErreur());
        }
    }
}
