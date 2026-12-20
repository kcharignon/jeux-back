<?php

declare(strict_types=1);

namespace App\Tests\Salle\Infrastructure\Realtime;

use App\Salle\Application\Query\LireEvenementsSalle\EvenementsSalleDTO;
use App\Salle\Application\Query\LireEvenementsSalle\EvenementSalleDTO;
use App\Salle\Application\Query\LireEvenementsSalle\LireEvenementsSalleQuery;
use App\Salle\Application\Query\LireSalle\JoueurDansSalleDTO;
use App\Salle\Application\Query\LireSalle\LireSalleQuery;
use App\Salle\Application\Query\LireSalle\SalleDTO;
use App\Salle\Domain\Exception\SalleException;
use App\Salle\Infrastructure\Realtime\DiffuseurDeSalle;
use App\Salle\Infrastructure\Realtime\EmetteurDeSalle;
use App\Salle\Infrastructure\Realtime\SuiviDesSalles;
use App\Shared\Infrastructure\Realtime\NotificationsPostgreSQL;
use App\Tests\Helper\Bus\StubQueryBus;
use App\Tests\Helper\Realtime\ConnexionEnregistree;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Contracts\Service\ResetInterface;

final class DiffuseurDeSalleTest extends TestCase
{
    private StubQueryBus $requetes;
    private SuiviDesSalles $suivi;
    private DiffuseurDeSalle $diffuseur;
    private ConnexionEnregistree $lea;
    private ConnexionEnregistree $bruno;
    /** @var list<string> */
    private array $journal = [];
    private int $remisesAZero = 0;

    protected function setUp(): void
    {
        $this->requetes = new StubQueryBus();
        $this->suivi = new SuiviDesSalles();
        $this->diffuseur = new DiffuseurDeSalle(
            $this->suivi,
            new EmetteurDeSalle($this->suivi),
            $this->requetes,
            new NotificationsPostgreSQL(DriverManager::getConnection(['driver' => 'pdo_pgsql', 'host' => '127.0.0.1', 'port' => 1])), // injoignable : jamais ouverte avec succes ici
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
        // Lea (LEAAAAAA) et Bruno (BRUNOAAA) suivent la salle, tous deux au seq 2
        $this->lea = new ConnexionEnregistree(1, 'uuid-lea');
        $this->bruno = new ConnexionEnregistree(2, 'uuid-bruno');
        $this->suivi->suivre('K7M2QX', $this->lea, 'LEAAAAAA', 2);
        $this->suivi->suivre('K7M2QX', $this->bruno, 'BRUNOAAA', 2);
    }

    /** @param array<string, mixed> $donnees */
    private function evenement(int $seq, string $type, array $donnees): EvenementSalleDTO
    {
        return new EvenementSalleDTO($seq, $type, $donnees, '2026-12-20T12:00:00+00:00');
    }

    public function testChaqueAbonneRecoitLesEvenementsQuiSuiventSonSeqUneSeuleFois(): void
    {
        // Given deux evenements nouveaux au journal
        $this->requetes->repondre(LireEvenementsSalleQuery::class, new EvenementsSalleDTO(4, false, [
            $this->evenement(3, 'membre.arrive', ['membre' => ['id' => 'CAMILLEA', 'pseudo' => 'Camille', 'estHote' => false]]),
            $this->evenement(4, 'membre.renomme', ['membreId' => 'CAMILLEA', 'pseudo' => 'Cam']),
        ]));

        // When on diffuse, puis qu'une seconde notification arrive pour les memes evenements
        $this->diffuseur->diffuser('K7M2QX');
        $this->diffuseur->diffuser('K7M2QX');

        // Then chacun les a recus une fois, dans l'ordre, avec leur seq
        foreach ([$this->lea, $this->bruno] as $connexion) {
            self::assertSame(['room.event', 'room.event'], $connexion->types());
            self::assertSame([3, 4], array_map(static fn ($m) => $m->seq, $connexion->messages()));
            self::assertSame('membre.arrive', $connexion->messages()[0]->payload['nom']);
        }
    }

    public function testUnNouveauSuiveurNeRecoitQueCeQuiLuiManque(): void
    {
        // Given Camille arrivee au seq 3 par son room.join
        $camille = new ConnexionEnregistree(3, 'uuid-camille');
        $this->suivi->suivre('K7M2QX', $camille, 'CAMILLEA', 3);
        $this->requetes->repondre(LireEvenementsSalleQuery::class, new EvenementsSalleDTO(4, false, [
            $this->evenement(3, 'membre.arrive', ['membre' => ['id' => 'CAMILLEA', 'pseudo' => 'Camille', 'estHote' => false]]),
            $this->evenement(4, 'membre.renomme', ['membreId' => 'CAMILLEA', 'pseudo' => 'Cam']),
        ]));

        $this->diffuseur->diffuser('K7M2QX');

        // Then elle n'a que le 4, les deux autres ont les deux ; la question posee part du plus ancien (2)
        self::assertSame([4], array_map(static fn ($m) => $m->seq, $camille->messages()));
        self::assertSame([3, 4], array_map(static fn ($m) => $m->seq, $this->lea->messages()));
        $requete = $this->requetes->requetes()[0];
        self::assertInstanceOf(LireEvenementsSalleQuery::class, $requete);
        self::assertSame(2, $requete->depuisSeq);
    }

    public function testUnMembreQuiPartRecoitSonDepartPuisPlusRienEtLesAutresVoientLaPresence(): void
    {
        // Given Bruno part (REST), puis Camille arrive juste apres
        $this->requetes->repondre(LireEvenementsSalleQuery::class, new EvenementsSalleDTO(4, false, [
            $this->evenement(3, 'membre.parti', ['membreId' => 'BRUNOAAA', 'nouvelHoteId' => null]),
            $this->evenement(4, 'membre.arrive', ['membre' => ['id' => 'CAMILLEA', 'pseudo' => 'Camille', 'estHote' => false]]),
        ]));

        $this->diffuseur->diffuser('K7M2QX');

        // Then Bruno a recu son depart (3) mais pas l'arrivee de Camille (4) ; Lea a les deux, puis la presence sans Bruno
        self::assertSame([3], array_map(static fn ($m) => $m->seq, $this->bruno->messages()));
        self::assertSame(['room.event', 'room.event', 'room.presence'], $this->lea->types());
        self::assertSame(['LEAAAAAA'], $this->lea->messages()[2]->payload['presents']);
        self::assertCount(1, $this->suivi->abonnes('K7M2QX'));
    }

    public function testRienDeNouveauNeFaitRienEnvoyer(): void
    {
        $this->requetes->repondre(LireEvenementsSalleQuery::class, new EvenementsSalleDTO(2, false, []));

        $this->diffuseur->diffuser('K7M2QX');

        self::assertSame([], $this->lea->messages());
    }

    public function testSansAbonneOnNeLitRien(): void
    {
        $this->diffuseur->diffuser('ZZZZZZ');

        self::assertSame([], $this->requetes->requetes());
    }

    public function testUneSalleExpireeNEstPlusSuivie(): void
    {
        // Given une salle disparue pendant que ses membres sont connectes
        $this->requetes->echouer(LireEvenementsSalleQuery::class, SalleException::introuvable());

        $this->diffuseur->diffuser('K7M2QX');

        // Then plus personne ne la suit, rien n'est envoye
        self::assertSame([], $this->suivi->codes());
        self::assertSame([], $this->lea->messages());
    }

    public function testUnAbonneEnRetardRecoitSonEtatEntierCalculePourLui(): void
    {
        // Given un journal purge au-dela de ce que Lea connait ; Bruno est deja a jour
        $this->suivi->arreter('K7M2QX', $this->bruno->id());
        $this->suivi->suivre('K7M2QX', $this->bruno, 'BRUNOAAA', 900);
        $this->requetes->repondre(LireEvenementsSalleQuery::class, new EvenementsSalleDTO(900, true, []));
        $this->requetes->repondre(LireSalleQuery::class, new SalleDTO('K7M2QX', 8, '2026-12-20T20:00:00+00:00', 900, [
            new JoueurDansSalleDTO('LEAAAAAA', 'Léa', true, true),
        ]));

        $this->diffuseur->diffuser('K7M2QX');

        // Then Lea a un snapshot et est desormais au seq 900 ; Bruno n'a rien recu
        self::assertSame(['room.snapshot'], $this->lea->types());
        self::assertSame([], $this->bruno->messages());
        self::assertSame(900, $this->suivi->abonnes('K7M2QX')[0]->seq);
    }

    public function testUnAbonneQuiNEstPlusMembreNeSuitPlusRien(): void
    {
        // Given un journal purge, et une salle qui n'a plus Lea parmi ses membres
        $this->requetes->repondre(LireEvenementsSalleQuery::class, new EvenementsSalleDTO(900, true, []));
        $this->requetes->echouer(LireSalleQuery::class, SalleException::pasDansLaSalle());

        $this->diffuseur->diffuser('K7M2QX');

        // Then personne n'est plus suivi (les deux sont en retard et refuses), rien n'est envoye
        self::assertSame([], $this->suivi->codes());
        self::assertSame([], $this->lea->messages());
    }

    public function testLeFiletDeSecuriteRelitLesSallesSuivies(): void
    {
        $this->requetes->repondre(LireEvenementsSalleQuery::class, new EvenementsSalleDTO(3, false, [$this->evenement(3, 'membre.renomme', ['membreId' => 'BRUNOAAA', 'pseudo' => 'Bruno2'])]));

        $this->diffuseur->relireEnSecurite();

        self::assertSame(['room.event'], $this->lea->types());
        self::assertSame(1, $this->remisesAZero);
        self::assertSame([], $this->journal);
    }

    public function testUneErreurDeLectureEstJournaliseeSansArreterLeProcessus(): void
    {
        // Given une base qui plante pendant la relecture
        $this->requetes->echouer(LireEvenementsSalleQuery::class, new \RuntimeException('base en panne'));

        // When le filet de securite passe
        $this->diffuseur->relireEnSecurite();

        // Then rien ne remonte, l'incident est journalise et les services remis a zero
        self::assertSame(['error Diffusion de salle en echec.'], $this->journal);
        self::assertSame(1, $this->remisesAZero);
    }

    public function testUneEcouteInjoignableEstJournaliseeSansArreterLeProcessus(): void
    {
        // Given la ligne LISTEN impossible a ouvrir (base injoignable)
        // When la sonde passe
        $this->diffuseur->sonderEnSecurite();

        // Then rien ne remonte : le prochain tour reessaie
        self::assertSame(['error Diffusion de salle en echec.'], $this->journal);
    }

    public function testRelireToutesLitChaqueSalleSuivie(): void
    {
        $this->suivi->suivre('ABCDEF', new ConnexionEnregistree(9, 'uuid-x'), 'XAAAAAAA', 0);
        $this->requetes->repondre(LireEvenementsSalleQuery::class, new EvenementsSalleDTO(2, false, []));

        $this->diffuseur->relireToutes();

        self::assertCount(2, $this->requetes->requetes());
    }
}
