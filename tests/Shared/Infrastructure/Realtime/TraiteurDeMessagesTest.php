<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Realtime;

use App\Salle\Domain\Exception\SalleException;
use App\Shared\Infrastructure\Realtime\TraiteurDeMessages;
use App\Shared\Infrastructure\Realtime\ValidateurDeMessages;
use App\Tests\Helper\Realtime\AuthentificateurEnMemoire;
use App\Tests\Helper\Realtime\ConnexionEnregistree;
use App\Tests\Helper\Realtime\MessageHandlerEspion;
use Doctrine\DBAL\Exception\ConnectionLost;
use Doctrine\DBAL\Driver\Exception as DriverException;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Contracts\Service\ResetInterface;

final class TraiteurDeMessagesTest extends TestCase
{
    private ConnexionEnregistree $connexion;
    private MessageHandlerEspion $salle;
    private AuthentificateurEnMemoire $authentificateur;
    private TraiteurDeMessages $traiteur;
    /** @var list<string> */
    private array $journal = [];
    private int $remisesAZero = 0;

    protected function setUp(): void
    {
        $this->connexion = new ConnexionEnregistree(1, 'joueur-1');
        $this->salle = new MessageHandlerEspion(['room.join', 'room.leave']);
        $this->authentificateur = new AuthentificateurEnMemoire();
        $journal = &$this->journal;
        $remises = &$this->remisesAZero;
        $this->traiteur = new TraiteurDeMessages(
            new ValidateurDeMessages(__DIR__.'/../../../../docs/realtime/schemas'),
            $this->authentificateur,
            [$this->salle],
            new class($remises) implements ResetInterface {
                public function __construct(private int &$remises)
                {
                }

                public function reset(): void
                {
                    ++$this->remises;
                }
            },
            new class($journal) extends AbstractLogger {
                /** @param list<string> $journal */
                public function __construct(private array &$journal)
                {
                }

                public function log($level, \Stringable|string $message, array $context = []): void
                {
                    $this->journal[] = sprintf('%s %s %s', is_string($level) ? $level : '?', $message, json_encode($context));
                }
            },
        );
    }

    public function testUnPingRecoitUnPongAvecLeMemeIdEtCompteCommeUneActivite(): void
    {
        // When le client envoie ping
        $this->traiteur->traiter($this->connexion, '{"v":1,"type":"ping","id":"p1","payload":{}}');

        // Then pong avec le meme id, le joueur est signale actif, les services sont remis a zero
        self::assertSame(['pong'], $this->connexion->types());
        self::assertSame('p1', $this->connexion->messages()[0]->id);
        self::assertSame(['joueur-1'], $this->authentificateur->activites());
        self::assertSame(1, $this->remisesAZero);
    }

    public function testUnMessageDeSalleVaAuHandlerDeSonType(): void
    {
        // When room.join
        $this->traiteur->traiter($this->connexion, '{"v":1,"type":"room.join","id":"c1","payload":{"code":"K7M2QX","seq":2}}');

        // Then le handler le recoit tel quel, rien n'est repondu par le traiteur
        self::assertCount(1, $this->salle->recus());
        self::assertSame(['code' => 'K7M2QX', 'seq' => 2], $this->salle->recus()[0]->payload);
        self::assertSame([], $this->connexion->types());
        self::assertSame(1, $this->remisesAZero);
    }

    public function testUnMessageIllisibleRecoitUneErreurSansEffet(): void
    {
        $this->traiteur->traiter($this->connexion, 'pas du json');

        self::assertSame('REQUETE_INVALIDE', $this->connexion->messages()[0]->payload['code']);
        self::assertSame([], $this->salle->recus());
    }

    public function testUneAutreVersionRecoitVersionNonSupportee(): void
    {
        $this->traiteur->traiter($this->connexion, '{"v":2,"type":"ping","id":"p1","payload":{}}');

        self::assertSame('VERSION_NON_SUPPORTEE', $this->connexion->messages()[0]->payload['code']);
        self::assertSame('p1', $this->connexion->messages()[0]->id);
    }

    public function testUnSecondHelloEstRefuse(): void
    {
        $this->traiteur->traiter($this->connexion, '{"v":1,"type":"hello","payload":{"ticket":"'.str_repeat('a', 43).'"}}');

        self::assertSame('REQUETE_INVALIDE', $this->connexion->messages()[0]->payload['code']);
    }

    public function testUneRegleMetierRefuseeDevientUneErreurDuMemeCode(): void
    {
        // Given un handler qui refuse : le joueur n'est pas dans la salle
        $this->salle->echouerAvec(SalleException::pasDansLaSalle());

        // When room.join
        $this->traiteur->traiter($this->connexion, '{"v":1,"type":"room.join","id":"c1","payload":{"code":"K7M2QX"}}');

        // Then error PAS_DANS_LA_SALLE avec l'id de l'intention
        $erreur = $this->connexion->messages()[0];
        self::assertSame('error', $erreur->type);
        self::assertSame('PAS_DANS_LA_SALLE', $erreur->payload['code']);
        self::assertSame('c1', $erreur->id);
    }

    public function testUnCodeMetierQueLeProtocoleNeConnaitPasDevientRequeteInvalide(): void
    {
        // Given une regle refusee dont le code n'est pas dans le protocole (salle pleine)
        $this->salle->echouerAvec(SalleException::pleine());

        $this->traiteur->traiter($this->connexion, '{"v":1,"type":"room.join","id":"c1","payload":{"code":"K7M2QX"}}');

        self::assertSame('REQUETE_INVALIDE', $this->connexion->messages()[0]->payload['code']);
    }

    public function testUneBaseCoupeeEstReessayeUneFois(): void
    {
        // Given une premiere tentative qui echoue sur une connexion perdue
        $this->salle->echouerAvec(new ConnectionLost(new class('perdue') extends \Exception implements DriverException {
            public function __construct(string $message)
            {
                parent::__construct($message);
            }

            public function getSQLState(): ?string
            {
                return null;
            }
        }, null));

        // When room.join
        $this->traiteur->traiter($this->connexion, '{"v":1,"type":"room.join","id":"c1","payload":{"code":"K7M2QX"}}');

        // Then le handler a ete appele deux fois et le client n'a rien vu
        self::assertCount(2, $this->salle->recus());
        self::assertSame([], $this->connexion->types());
    }

    public function testUneErreurInattendueDonneErreurInterneEtLeProcessusContinue(): void
    {
        // Given un handler qui plante avec un message qui contient une donnee de joueur
        $this->salle->echouerAvec(new \RuntimeException('boom pour Lea'));

        // When room.join
        $this->traiteur->traiter($this->connexion, '{"v":1,"type":"room.join","id":"c1","payload":{"code":"K7M2QX"}}');

        // Then le client recoit ERREUR_INTERNE, l'incident est journalise, les services sont remis a zero
        self::assertSame('ERREUR_INTERNE', $this->connexion->messages()[0]->payload['code']);
        self::assertCount(1, $this->journal);
        self::assertStringContainsString('RuntimeException', $this->journal[0]);
        self::assertSame(1, $this->remisesAZero);
    }

    public function testLaFermetureEstSignaleeATousLesHandlersMemeSiUnEchoue(): void
    {
        // Given un handler qui echoue a la fermeture, et un second
        $autre = new MessageHandlerEspion(['jeu.action']);
        $this->salle->echouerALaFermeture(new \RuntimeException('plante'));
        $traiteur = new TraiteurDeMessages(
            new ValidateurDeMessages(__DIR__.'/../../../../docs/realtime/schemas'),
            $this->authentificateur,
            [$this->salle, $autre],
            new class implements ResetInterface {
                public function reset(): void
                {
                }
            },
            new class extends AbstractLogger {
                public function log($level, \Stringable|string $message, array $context = []): void
                {
                }
            },
        );

        // When la connexion se ferme
        $traiteur->surFermeture($this->connexion);

        // Then les deux ont ete prevenus
        self::assertSame([$this->connexion], $this->salle->fermees());
        self::assertSame([$this->connexion], $autre->fermees());
    }
}
