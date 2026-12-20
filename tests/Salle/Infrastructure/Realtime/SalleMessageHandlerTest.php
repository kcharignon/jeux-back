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
use App\Salle\Infrastructure\Realtime\EmetteurDeSalle;
use App\Salle\Infrastructure\Realtime\SalleMessageHandler;
use App\Salle\Infrastructure\Realtime\SuiviDesSalles;
use App\Shared\Application\Realtime\Message;
use App\Tests\Helper\Bus\StubQueryBus;
use App\Tests\Helper\Realtime\ConnexionEnregistree;
use PHPUnit\Framework\TestCase;

final class SalleMessageHandlerTest extends TestCase
{
    private StubQueryBus $requetes;
    private SuiviDesSalles $suivi;
    private SalleMessageHandler $handler;

    protected function setUp(): void
    {
        $this->requetes = new StubQueryBus();
        $this->suivi = new SuiviDesSalles();
        $this->handler = new SalleMessageHandler($this->requetes, $this->suivi, new EmetteurDeSalle($this->suivi));
        // Lea (membre LEAAAAAA) et Bruno (membre BRUNOAAA) sont dans la salle K7M2QX, au 4e evenement
        $this->requetes->repondre(LireSalleQuery::class, $this->salle(4, 'LEAAAAAA'));
    }

    private function salle(int $seq, string $moi): SalleDTO
    {
        return new SalleDTO('K7M2QX', 8, '2026-12-20T20:00:00+00:00', $seq, [
            new JoueurDansSalleDTO('LEAAAAAA', 'Léa', true, 'LEAAAAAA' === $moi),
            new JoueurDansSalleDTO('BRUNOAAA', 'Bruno', false, 'BRUNOAAA' === $moi),
        ]);
    }

    private function rejoindre(ConnexionEnregistree $connexion, ?int $seq = null, string $id = 'c1'): void
    {
        $this->handler->traiter($connexion, new Message('room.join', null === $seq ? ['code' => 'K7M2QX'] : ['code' => 'K7M2QX', 'seq' => $seq], $id));
    }

    public function testLeHandlerDeclareLesTypesDeSalle(): void
    {
        self::assertSame(['room.join', 'room.leave'], $this->handler->types());
    }

    public function testRejoindreSansSeqDonneLEtatPuisLAccuseEtLaPresence(): void
    {
        // Given Lea connectee
        $lea = new ConnexionEnregistree(1, 'uuid-lea');

        // When elle suit la salle sans dire d'ou elle vient
        $this->rejoindre($lea);

        // Then snapshot (estMoi pour elle), ack avec le seq courant, presence : dans cet ordre
        self::assertSame(['room.snapshot', 'ack', 'room.presence'], $lea->types());
        [$snapshot, $accuse, $presence] = $lea->messages();
        self::assertSame([
            'salle' => [
                'code' => 'K7M2QX', 'capacite' => 8, 'expireLe' => '2026-12-20T20:00:00+00:00', 'seq' => 4,
                'joueurs' => [
                    ['id' => 'LEAAAAAA', 'pseudo' => 'Léa', 'estHote' => true, 'estMoi' => true],
                    ['id' => 'BRUNOAAA', 'pseudo' => 'Bruno', 'estHote' => false, 'estMoi' => false],
                ],
                'partie' => null,
            ],
            'presents' => ['LEAAAAAA'],
        ], $snapshot->payload);
        self::assertSame('c1', $accuse->id);
        self::assertSame(['seq' => 4], $accuse->payload);
        self::assertSame(['code' => 'K7M2QX', 'presents' => ['LEAAAAAA']], $presence->payload);
    }

    public function testRejoindreAvecUnSeqRejoueLesEvenementsManquantsSansEtat(): void
    {
        // Given un journal qui couvre le seq 2 du client : evenements 3 et 4
        $this->requetes->repondre(LireEvenementsSalleQuery::class, new EvenementsSalleDTO(4, false, [
            new EvenementSalleDTO(3, 'membre.arrive', ['membre' => ['id' => 'BRUNOAAA', 'pseudo' => 'Bruno', 'estHote' => false]], '2026-12-20T12:00:00+00:00'),
            new EvenementSalleDTO(4, 'membre.renomme', ['membreId' => 'BRUNOAAA', 'pseudo' => 'Bruno2'], '2026-12-20T12:01:00+00:00'),
        ]));
        $lea = new ConnexionEnregistree(1, 'uuid-lea');

        // When Lea reprend au seq 2
        $this->rejoindre($lea, 2);

        // Then les deux evenements avec leur seq, puis ack(4), puis presence ; pas de snapshot
        self::assertSame(['room.event', 'room.event', 'ack', 'room.presence'], $lea->types());
        self::assertSame(3, $lea->messages()[0]->seq);
        self::assertSame(['code' => 'K7M2QX', 'nom' => 'membre.arrive', 'donnees' => ['membre' => ['id' => 'BRUNOAAA', 'pseudo' => 'Bruno', 'estHote' => false]]], $lea->messages()[0]->payload);
        self::assertSame(4, $lea->messages()[1]->seq);
        self::assertSame(['seq' => 4], $lea->messages()[2]->payload);
        $requete = $this->requetes->requetes()[1];
        self::assertInstanceOf(LireEvenementsSalleQuery::class, $requete);
        self::assertSame(2, $requete->depuisSeq);
    }

    public function testUnClientDejaAJourNeRecoitQueLAccuse(): void
    {
        // Given un client au seq 4, journal a 4 (rien a rejouer)
        $this->requetes->repondre(LireEvenementsSalleQuery::class, new EvenementsSalleDTO(4, false, []));
        $lea = new ConnexionEnregistree(1, 'uuid-lea');

        $this->rejoindre($lea, 4);

        self::assertSame(['ack', 'room.presence'], $lea->types());
        self::assertSame(['seq' => 4], $lea->messages()[0]->payload);
    }

    public function testUnClientTropEnRetardRecoitUnInstantane(): void
    {
        // Given un journal qui a purge ce que le client demande
        $this->requetes->repondre(LireEvenementsSalleQuery::class, new EvenementsSalleDTO(900, true, []));
        $lea = new ConnexionEnregistree(1, 'uuid-lea');

        $this->rejoindre($lea, 2);

        // Then l'etat entier, accuse avec le seq de CET etat
        self::assertSame(['room.snapshot', 'ack', 'room.presence'], $lea->types());
        self::assertSame(['seq' => 4], $lea->messages()[1]->payload);
    }

    public function testUnNonMembreEstRefuseEtNeSuitRien(): void
    {
        // Given une salle dont Lea n'est pas membre
        $this->requetes->echouer(LireSalleQuery::class, SalleException::pasDansLaSalle());
        $intruse = new ConnexionEnregistree(1, 'uuid-intruse');

        // Then room.join leve PAS_DANS_LA_SALLE (le traiteur en fait un `error`), aucun suivi, rien d'envoye
        try {
            $this->rejoindre($intruse);
            self::fail('Le join aurait du etre refuse.');
        } catch (SalleException $e) {
            self::assertSame('PAS_DANS_LA_SALLE', $e->codeErreur());
        }
        self::assertSame([], $this->suivi->codes());
        self::assertSame([], $intruse->messages());
    }

    public function testLaPresenceEstAnnonceeATousLesSuiveurs(): void
    {
        // Given Lea qui suit la salle
        $lea = new ConnexionEnregistree(1, 'uuid-lea');
        $this->rejoindre($lea);
        $lea->vider();

        // When Bruno la suit aussi
        $this->requetes->repondre(LireSalleQuery::class, $this->salle(4, 'BRUNOAAA'));
        $bruno = new ConnexionEnregistree(2, 'uuid-bruno');
        $this->rejoindre($bruno);

        // Then Lea recoit la presence a deux, et Bruno son snapshot (estMoi pour lui) avec les deux presents
        self::assertSame(['room.presence'], $lea->types());
        self::assertSame(['BRUNOAAA', 'LEAAAAAA'], $lea->messages()[0]->payload['presents']);
        $snapshot = $bruno->messages()[0];
        self::assertSame(['BRUNOAAA', 'LEAAAAAA'], $snapshot->payload['presents']);
        $salle = $snapshot->payload['salle'];
        self::assertIsArray($salle);
        self::assertIsArray($salle['joueurs']);
        self::assertSame([false, true], array_column($salle['joueurs'], 'estMoi'));
    }

    public function testDeuxOngletsDuMemeMembreNeFontQuUnPresent(): void
    {
        // Given Lea sur son telephone et sur son ordinateur
        $telephone = new ConnexionEnregistree(1, 'uuid-lea');
        $ordinateur = new ConnexionEnregistree(2, 'uuid-lea');

        $this->rejoindre($telephone);
        $this->rejoindre($ordinateur);

        // Then un seul present, et les deux recoivent la presence
        self::assertSame(['LEAAAAAA'], $ordinateur->messages()[0]->payload['presents']);
        self::assertSame(['room.snapshot', 'ack', 'room.presence', 'room.presence'], $telephone->types());
        self::assertSame(['LEAAAAAA'], $telephone->messages()[3]->payload['presents']);
    }

    public function testRejoindreDeuxFoisRemplaceLeSuiviEtReRepond(): void
    {
        $lea = new ConnexionEnregistree(1, 'uuid-lea');

        $this->rejoindre($lea);
        $this->rejoindre($lea, null, 'c2');

        self::assertCount(1, $this->suivi->abonnes('K7M2QX'));
        self::assertSame(['room.snapshot', 'ack', 'room.presence', 'room.snapshot', 'ack', 'room.presence'], $lea->types());
        self::assertSame('c2', $lea->messages()[4]->id);
    }

    public function testQuitterAccuseEtPrevientLesAutres(): void
    {
        // Given Lea et Bruno qui suivent la salle
        $lea = new ConnexionEnregistree(1, 'uuid-lea');
        $bruno = new ConnexionEnregistree(2, 'uuid-bruno');
        $this->rejoindre($lea);
        $this->requetes->repondre(LireSalleQuery::class, $this->salle(4, 'BRUNOAAA'));
        $this->rejoindre($bruno);
        $lea->vider();
        $bruno->vider();

        // When Bruno ne suit plus la salle
        $this->handler->traiter($bruno, new Message('room.leave', ['code' => 'K7M2QX'], 'q1'));

        // Then accuse sans seq pour lui, presence a Lea sans lui ; il ne recoit plus rien
        self::assertSame(['ack'], $bruno->types());
        self::assertSame('q1', $bruno->messages()[0]->id);
        self::assertSame([], $bruno->messages()[0]->payload);
        self::assertSame(['LEAAAAAA'], $lea->messages()[0]->payload['presents']);
        self::assertSame(1, count($this->suivi->abonnes('K7M2QX')));
    }

    public function testQuitterUneSalleQuOnNeSuitPasEstAccuseSansBruit(): void
    {
        $lea = new ConnexionEnregistree(1, 'uuid-lea');

        $this->handler->traiter($lea, new Message('room.leave', ['code' => 'K7M2QX'], 'q1'));

        self::assertSame(['ack'], $lea->types());
    }

    public function testLaFermetureDUneConnexionPrevientLesAutres(): void
    {
        // Given Lea et Bruno
        $lea = new ConnexionEnregistree(1, 'uuid-lea');
        $bruno = new ConnexionEnregistree(2, 'uuid-bruno');
        $this->rejoindre($lea);
        $this->requetes->repondre(LireSalleQuery::class, $this->salle(4, 'BRUNOAAA'));
        $this->rejoindre($bruno);
        $lea->vider();

        // When la connexion de Bruno tombe
        $this->handler->surFermeture($bruno);

        // Then Lea voit qu'il est parti (presence), et plus rien n'est suivi par lui
        self::assertSame(['LEAAAAAA'], $lea->messages()[0]->payload['presents']);
        self::assertSame(['K7M2QX'], $this->suivi->codes());

        // Et quand Lea tombe aussi, plus personne ne suit la salle (et personne n'est prevenu)
        $this->handler->surFermeture($lea);
        self::assertSame([], $this->suivi->codes());
    }

    public function testUnMembreNonTrouveDansSaSalleEstUneErreurDeProgramme(): void
    {
        // Given une reponse incoherente : la salle lue ne contient personne qui soit « moi »
        $this->requetes->repondre(LireSalleQuery::class, $this->salle(4, 'PERSONNE'));

        $this->expectException(\LogicException::class);
        $this->rejoindre(new ConnexionEnregistree(1, 'uuid-lea'));
    }
}
