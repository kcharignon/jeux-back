<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Infrastructure\Realtime;

use App\Jeu\Application\Query\LirePartie\EvenementPartieDTO;
use App\Jeu\Application\Query\LirePartie\LirePartieQuery;
use App\Jeu\Application\Query\LirePartie\PartieDTO;
use App\Jeu\Domain\Exception\PartieException;
use App\Jeu\Infrastructure\Realtime\DiffuseurDePartie;
use App\Jeu\Infrastructure\Realtime\EmetteurDePartie;
use App\Jeu\Infrastructure\Realtime\SuiviDesParties;
use App\Shared\Application\Bus\QueryInterface;
use App\Shared\Application\Realtime\Message;
use App\Shared\Infrastructure\Realtime\NotificationsPostgreSQL;
use App\Tests\Helper\Bus\QueryBusParFonction;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\Realtime\ConnexionEnregistree;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Contracts\Service\ResetInterface;

final class DiffuseurDePartieTest extends TestCase
{
    private const PARTIE = 'P1';

    private SuiviDesParties $suivi;
    private DiffuseurDePartie $diffuseur;
    private ConnexionEnregistree $lea;
    private ConnexionEnregistree $bruno;
    private QueryBusParFonction $requetes;
    /** @var list<EvenementPartieDTO> les evenements de l'action 6 visibles de Lea */
    private array $evenementsDeLea = [];
    /** @var list<EvenementPartieDTO> les evenements de l'action 6 visibles de Bruno */
    private array $evenementsDeBruno = [];
    private int $seqCourant = 6;
    private ?\Throwable $echec = null;
    /** @var list<string> */
    private array $journal = [];
    private int $remisesAZero = 0;

    protected function setUp(): void
    {
        $this->suivi = new SuiviDesParties();
        $this->requetes = new QueryBusParFonction($this->repondre(...));
        $this->diffuseur = new DiffuseurDePartie(
            $this->suivi,
            new EmetteurDePartie(new FrozenClock('2026-12-20T12:00:00+00:00')),
            $this->requetes,
            new NotificationsPostgreSQL(DriverManager::getConnection(['driver' => 'pdo_pgsql', 'host' => '127.0.0.1', 'port' => 1])), // injoignable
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
        $this->lea = new ConnexionEnregistree(1, 'uuid-lea');
        $this->bruno = new ConnexionEnregistree(2, 'uuid-bruno');
        $this->suivi->suivre(self::PARTIE, $this->lea, 'LEAAAAAA', 5);
        $this->suivi->suivre(self::PARTIE, $this->bruno, 'BRUNOAAA', 5);
    }

    private function repondre(QueryInterface $requete): PartieDTO
    {
        \assert($requete instanceof LirePartieQuery);
        if (null !== $this->echec) {
            throw $this->echec;
        }
        $evenements = 'LEAAAAAA' === $requete->membreId ? $this->evenementsDeLea : $this->evenementsDeBruno;

        return new PartieDTO(self::PARTIE, 'dessine-des-mots', $this->seqCourant, false, $requete->avecVue ? ['phase' => 'dessin', 'moi' => $requete->membreId, 'dessin' => []] : null, $evenements);
    }

    /** @return array<mixed, mixed> */
    private function vueDe(Message $snapshot): array
    {
        self::assertIsArray($snapshot->payload['vue']);

        return $snapshot->payload['vue'];
    }

    public function testUnSimpleTraitEstRelayeSansRafraichirLaVue(): void
    {
        // Given un trait de dessin a l'action 6, vu de tous
        $trait = new EvenementPartieDTO(6, 'dessin.action', ['index' => 0, 'action' => ['op' => 'annuler']]);
        $this->evenementsDeLea = $this->evenementsDeBruno = [$trait];

        // When on diffuse
        $this->diffuseur->diffuser(self::PARTIE);

        // Then chacun recoit l'evenement et rien d'autre, et passe au numero 6
        foreach ([$this->lea, $this->bruno] as $connexion) {
            self::assertSame(['game.event'], $connexion->types());
            self::assertSame(6, $connexion->messages()[0]->seq);
        }
        self::assertSame([6, 6], array_map(static fn ($a): int => $a->seq, $this->suivi->abonnes(self::PARTIE)));
        // Une seule lecture pour deux membres differents (une par membre), sans vue
        self::assertCount(2, $this->requetes->requetes());
    }

    public function testUneActionQuiChangeLEtatDonneLaVuePropreAChacunEtLesEvenementsQuiLeurSontAdresses(): void
    {
        // Given Bruno a devine : Bruno recoit son resultat (prive), tous apprennent qu'il a trouve, et un evenement interne (phase) n'est pas relaye
        $this->evenementsDeBruno = [
            new EvenementPartieDTO(6, 'tentative.resultat', ['texte' => 'jet ski', 'trouve' => true]),
            new EvenementPartieDTO(6, 'joueur.a_trouve', ['joueur' => 'BRUNOAAA']),
            new EvenementPartieDTO(6, 'manche.revelation', ['mot' => 'jet-ski']),
        ];
        $this->evenementsDeLea = [
            new EvenementPartieDTO(6, 'joueur.a_trouve', ['joueur' => 'BRUNOAAA']),
            new EvenementPartieDTO(6, 'manche.revelation', ['mot' => 'jet-ski']),
        ];

        $this->diffuseur->diffuser(self::PARTIE);

        // Then Bruno : son resultat, « a trouve », puis SA vue ; Lea : « a trouve », puis SA vue (pas le resultat de Bruno)
        self::assertSame(['game.event', 'game.event', 'game.snapshot'], $this->bruno->types());
        self::assertSame(['tentative.resultat', 'joueur.a_trouve'], array_map(static fn ($m) => $m->payload['nom'], array_slice($this->bruno->messages(), 0, 2)));
        self::assertSame(['game.event', 'game.snapshot'], $this->lea->types());
        self::assertSame('joueur.a_trouve', $this->lea->messages()[0]->payload['nom']);
        self::assertSame('LEAAAAAA', $this->vueDe($this->lea->messages()[1])['moi']);
        self::assertSame('BRUNOAAA', $this->vueDe($this->bruno->messages()[2])['moi']);
        self::assertSame(6, $this->lea->messages()[1]->payload['seq']);
    }

    public function testDeuxConnexionsDUnMemeMembreAuMemeNumeroPartagentUneLecture(): void
    {
        $autreOnglet = new ConnexionEnregistree(3, 'uuid-lea');
        $this->suivi->suivre(self::PARTIE, $autreOnglet, 'LEAAAAAA', 5);
        $this->evenementsDeLea = $this->evenementsDeBruno = [new EvenementPartieDTO(6, 'manche.commence', [])];

        $this->diffuseur->diffuser(self::PARTIE);

        self::assertSame(['game.snapshot'], $this->lea->types());
        self::assertSame(['game.snapshot'], $autreOnglet->types());
        // Deux lectures sans vue (une par membre), puis deux avec : jamais une lecture par connexion
        self::assertCount(4, $this->requetes->requetes());
    }

    public function testRienDeNouveauNeFaitRienEnvoyer(): void
    {
        $this->seqCourant = 5;

        $this->diffuseur->diffuser(self::PARTIE);

        self::assertSame([], $this->lea->messages());
        self::assertSame([], $this->bruno->messages());
    }

    public function testSiPersonneNePeutVoirLEvenementLaVueEstQuandMemeRafraichie(): void
    {
        // Un evenement prive pour quelqu'un d'autre a fait avancer la partie : ce membre n'en voit rien, mais sa vue peut avoir change
        $this->diffuseur->diffuser(self::PARTIE);

        self::assertSame(['game.snapshot'], $this->lea->types());
    }

    public function testSansAbonneOnNeLitRien(): void
    {
        $this->diffuseur->diffuser('inconnue');

        self::assertSame([], $this->requetes->requetes());
    }

    public function testUnePartieDisparueNEstPlusSuivie(): void
    {
        $this->echec = PartieException::introuvable();

        $this->diffuseur->diffuser(self::PARTIE);

        self::assertSame([], $this->suivi->parties());
        self::assertSame([], $this->lea->messages());
    }

    public function testLeFiletDeSecuriteRelitLesPartiesSuivies(): void
    {
        $this->evenementsDeLea = $this->evenementsDeBruno = [new EvenementPartieDTO(6, 'dessin.action', ['index' => 0, 'action' => ['op' => 'annuler']])];

        $this->diffuseur->relireEnSecurite();

        self::assertSame(['game.event'], $this->lea->types());
        self::assertSame(1, $this->remisesAZero);
        self::assertSame([], $this->journal);
    }

    public function testUneErreurDeLectureEstJournaliseeSansArreterLeProcessus(): void
    {
        $this->echec = new \RuntimeException('base en panne');

        $this->diffuseur->relireEnSecurite();

        self::assertSame(['error Diffusion de partie en echec.'], $this->journal);
        self::assertSame(1, $this->remisesAZero);
    }

    public function testUneEcouteInjoignableEstJournaliseeSansArreterLeProcessus(): void
    {
        $this->diffuseur->sonderEnSecurite();

        self::assertSame(['error Diffusion de partie en echec.'], $this->journal);
    }
}
