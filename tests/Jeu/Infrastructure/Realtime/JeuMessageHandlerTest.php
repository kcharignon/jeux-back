<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Infrastructure\Realtime;

use App\Jeu\Application\Command\AppliquerAction\AppliquerActionCommand;
use App\Jeu\Application\Query\LireMembreDePartie\LireMembreDePartieQuery;
use App\Jeu\Application\Query\LireMembreDePartie\MembreDePartieDTO;
use App\Jeu\Application\Query\LirePartie\LirePartieQuery;
use App\Jeu\Application\Query\LirePartie\PartieDTO;
use App\Jeu\Domain\Exception\PartieException;
use App\Jeu\Infrastructure\Realtime\EmetteurDePartie;
use App\Jeu\Infrastructure\Realtime\JeuMessageHandler;
use App\Jeu\Infrastructure\Realtime\SuiviDesParties;
use App\Shared\Application\Realtime\Message;
use App\Tests\Helper\Bus\SpyCommandBus;
use App\Tests\Helper\Bus\StubQueryBus;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\Realtime\ConnexionEnregistree;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class JeuMessageHandlerTest extends TestCase
{
    private StubQueryBus $requetes;
    private SpyCommandBus $commandes;
    private SuiviDesParties $suivi;
    private JeuMessageHandler $handler;
    private string $partieId;

    protected function setUp(): void
    {
        $this->partieId = ControlledUuidGenerator::identifiant(9);
        $this->requetes = new StubQueryBus();
        $this->commandes = new SpyCommandBus();
        $this->suivi = new SuiviDesParties();
        $this->handler = new JeuMessageHandler($this->requetes, $this->commandes, $this->suivi, new EmetteurDePartie(new FrozenClock('2026-12-20T12:00:00+00:00')));
        $this->requetes->repondre(LireMembreDePartieQuery::class, new MembreDePartieDTO('MEMBREAB'));
        $this->requetes->repondre(LirePartieQuery::class, new PartieDTO($this->partieId, 'dessine-des-mots', 5, false, ['phase' => 'dessin', 'dessin' => [['op' => 'annuler'], ['op' => 'annuler']]], []));
    }

    public function testLeHandlerDeclareLesTypesDeJeu(): void
    {
        self::assertSame(['game.join', 'game.leave', 'game.action'], $this->handler->types());
    }

    public function testRejoindreDonneLaVueLeDessinPuisLAccuseAvecLeSeqEtSuitLaPartie(): void
    {
        $lea = new ConnexionEnregistree(1, 'uuid-lea');

        $this->handler->traiter($lea, new Message('game.join', ['partieId' => $this->partieId], 'j1'));

        // Then l'instantane (sans le dessin, qui est compte), le dessin, puis l'accuse au seq lu
        self::assertSame(['game.snapshot', 'game.dessin', 'ack'], $lea->types());
        $snapshot = $lea->messages()[0]->payload;
        self::assertSame(5, $snapshot['seq']);
        self::assertIsArray($snapshot['vue']);
        self::assertSame(2, $snapshot['vue']['dessinCompte']);
        self::assertArrayNotHasKey('dessin', $snapshot['vue']);
        self::assertSame(['j1', ['seq' => 5]], [$lea->messages()[2]->id, $lea->messages()[2]->payload]);

        // Et la connexion suit la partie en tant que le membre trouve par le joueur (jamais l'uuid), au seq lu
        $abonne = $this->suivi->abonne($this->partieId, 1);
        self::assertSame(['MEMBREAB', 5], [$abonne?->membreId, $abonne?->seq]);
        $demande = $this->requetes->requetes()[0];
        self::assertInstanceOf(LireMembreDePartieQuery::class, $demande);
        self::assertSame('uuid-lea', $demande->joueurId);
    }

    public function testRejoindreSansDessinNEnvoieQueLInstantaneEtLAccuse(): void
    {
        $this->requetes->repondre(LirePartieQuery::class, new PartieDTO($this->partieId, 'dessine-des-mots', 1, false, ['phase' => 'choix', 'dessin' => []], []));
        $lea = new ConnexionEnregistree(1, 'uuid-lea');

        $this->handler->traiter($lea, new Message('game.join', ['partieId' => $this->partieId], 'j1'));

        self::assertSame(['game.snapshot', 'ack'], $lea->types());
    }

    public function testUneJointureRepeteeRemplaceLaPrecedente(): void
    {
        $lea = new ConnexionEnregistree(1, 'uuid-lea');

        $this->handler->traiter($lea, new Message('game.join', ['partieId' => $this->partieId], 'j1'));
        $this->handler->traiter($lea, new Message('game.join', ['partieId' => $this->partieId], 'j2'));

        self::assertCount(1, $this->suivi->abonnes($this->partieId));
    }

    public function testUnePartieQueLeJoueurNeJouePasEstRefuseeSansRienSuivre(): void
    {
        $this->requetes->echouer(LireMembreDePartieQuery::class, PartieException::introuvable());

        $this->expectExceptionObject(PartieException::introuvable());
        try {
            $this->handler->traiter(new ConnexionEnregistree(1, 'uuid-lea'), new Message('game.join', ['partieId' => $this->partieId], 'j1'));
        } finally {
            self::assertSame([], $this->suivi->parties());
        }
    }

    public function testUneActionPartAvecLIdentifiantPublicEtUneCleParMembre(): void
    {
        $lea = new ConnexionEnregistree(1, 'uuid-lea');
        $this->handler->traiter($lea, new Message('game.join', ['partieId' => $this->partieId], 'j1'));

        // When elle devine
        $this->handler->traiter($lea, new Message('game.action', ['partieId' => $this->partieId, 'type' => 'deviner', 'donnees' => ['texte' => 'jet ski']], 'a1'));

        // Then la commande porte le membre (pas l'uuid), la cle d'idempotence est propre a ce membre, et l'accuse suit
        $commande = $this->commandes->commandes()[0];
        self::assertEquals(new AppliquerActionCommand($this->partieId, 'MEMBREAB:a1', 'deviner', 'MEMBREAB', ['texte' => 'jet ski']), $commande);
        self::assertSame('ack', $lea->types()[3]);
        self::assertSame('a1', $lea->messages()[3]->id);
    }

    public function testUneActionDansUnePartieNonSuivieEstRefusee(): void
    {
        $lea = new ConnexionEnregistree(1, 'uuid-lea');

        $this->handler->traiter($lea, new Message('game.action', ['partieId' => $this->partieId, 'type' => 'deviner', 'donnees' => ['texte' => 'x']], 'a1'));

        self::assertSame([], $this->commandes->commandes());
        self::assertSame(['error'], $lea->types());
        self::assertSame([['code' => 'PARTIE_INTROUVABLE'], 'a1'], [$lea->messages()[0]->payload, $lea->messages()[0]->id]);
    }

    public function testQuitterEtFermerArretentLeSuivi(): void
    {
        $lea = new ConnexionEnregistree(1, 'uuid-lea');
        $this->handler->traiter($lea, new Message('game.join', ['partieId' => $this->partieId], 'j1'));

        $this->handler->traiter($lea, new Message('game.leave', ['partieId' => $this->partieId], 'q1'));
        self::assertSame([], $this->suivi->parties());
        self::assertSame(['q1', []], [$lea->messages()[3]->id, $lea->messages()[3]->payload]);

        $this->handler->traiter($lea, new Message('game.join', ['partieId' => $this->partieId], 'j2'));
        $this->handler->surFermeture($lea);
        self::assertSame([], $this->suivi->parties());
    }
}
