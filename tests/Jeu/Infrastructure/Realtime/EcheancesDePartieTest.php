<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Infrastructure\Realtime;

use App\Jeu\Application\Command\AppliquerAction\AppliquerActionCommand;
use App\Jeu\Application\Query\ListerPartiesEchues\ListerPartiesEchuesQuery;
use App\Jeu\Application\Query\ListerPartiesEchues\PartieEchueDTO;
use App\Jeu\Application\Query\ListerPartiesEchues\PartiesEchuesDTO;
use App\Jeu\Domain\Exception\PartieException;
use App\Jeu\Infrastructure\Realtime\EcheancesDePartie;
use App\Tests\Helper\Bus\SpyCommandBus;
use App\Tests\Helper\Bus\StubQueryBus;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Contracts\Service\ResetInterface;

final class EcheancesDePartieTest extends TestCase
{
    private StubQueryBus $requetes;
    private SpyCommandBus $commandes;
    private EcheancesDePartie $echeances;
    /** @var list<string> */
    private array $journal = [];
    private int $remisesAZero = 0;

    protected function setUp(): void
    {
        $this->requetes = new StubQueryBus();
        $this->commandes = new SpyCommandBus();
        $this->echeances = new EcheancesDePartie(
            $this->requetes,
            $this->commandes,
            new class($this->remisesAZero) implements ResetInterface {
                public function __construct(private int &$remises)
                {
                }

                public function reset(): void
                {
                    ++$this->remises;
                }
            },
            new class($this->journal) extends AbstractLogger {
                /** @param list<string> $journal */
                public function __construct(private array &$journal)
                {
                }

                public function log($level, \Stringable|string $message, array $context = []): void
                {
                    $this->journal[] = sprintf('%s %s', is_string($level) ? $level : '?', $message);
                }
            },
        );
    }

    public function testChaquePartieEchueRecoitLeTempsEcouleAvecUneCleParNumero(): void
    {
        $this->requetes->repondre(ListerPartiesEchuesQuery::class, new PartiesEchuesDTO([new PartieEchueDTO('P1', 4), new PartieEchueDTO('P2', 9)]));

        $this->echeances->sonderEnSecurite();

        self::assertEquals(
            [new AppliquerActionCommand('P1', 'temps-4', 'temps_ecoule', null), new AppliquerActionCommand('P2', 'temps-9', 'temps_ecoule', null)],
            $this->commandes->commandes(),
        );
        // Les services sont remis a zero apres chaque partie puis apres le tour
        self::assertSame(3, $this->remisesAZero);
        self::assertSame([], $this->journal);
    }

    public function testUnRefusDesReglesEstJournaliseUneSeuleFoisParNumeroEtNArretePasLesAutres(): void
    {
        // Given une partie dont le temps est refuse (trop tot), et une autre normale
        $this->requetes->repondre(ListerPartiesEchuesQuery::class, new PartiesEchuesDTO([new PartieEchueDTO('P1', 4)]));
        $this->commandes->echouer(PartieException::introuvable());

        // When le sondage passe trois fois au meme numero
        $this->echeances->sonderEnSecurite();
        $this->echeances->sonderEnSecurite();
        $this->echeances->sonderEnSecurite();

        // Then un seul avertissement, la commande est retentee a chaque tour
        self::assertCount(1, $this->journal);
        self::assertStringStartsWith('warning Temps ecoule refuse', $this->journal[0]);
        self::assertCount(3, $this->commandes->commandes());

        // Et au numero suivant, on le signale de nouveau
        $this->requetes->repondre(ListerPartiesEchuesQuery::class, new PartiesEchuesDTO([new PartieEchueDTO('P1', 5)]));
        $this->echeances->sonderEnSecurite();
        self::assertCount(2, $this->journal);
    }

    public function testUnePartieQuiNEstPlusEchueEstOublieeEtUneErreurDeBaseEstJournalisee(): void
    {
        // Given un refus signale, puis plus aucune partie echue : la memoire se vide
        $this->requetes->repondre(ListerPartiesEchuesQuery::class, new PartiesEchuesDTO([new PartieEchueDTO('P1', 4)]));
        $this->commandes->echouer(PartieException::introuvable());
        $this->echeances->sonderEnSecurite();
        $this->requetes->repondre(ListerPartiesEchuesQuery::class, new PartiesEchuesDTO([]));
        $this->echeances->sonderEnSecurite();

        // When elle redevient echue au meme numero, le refus est signale de nouveau
        $this->requetes->repondre(ListerPartiesEchuesQuery::class, new PartiesEchuesDTO([new PartieEchueDTO('P1', 4)]));
        $this->echeances->sonderEnSecurite();
        self::assertCount(2, $this->journal);

        // Et une base en panne ne remonte pas
        $this->requetes->echouer(ListerPartiesEchuesQuery::class, new \RuntimeException('base en panne'));
        $this->echeances->sonderEnSecurite();
        self::assertContains('error Echeances de parties en echec.', $this->journal);
    }
}
