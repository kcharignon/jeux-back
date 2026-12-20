<?php

declare(strict_types=1);

namespace App\Tests\Identite\Infrastructure\Http\Api\ChangerPseudo;

use App\Identite\Application\Command\ChangerPseudo\ChangerPseudoCommand;
use App\Identite\Application\Query\LireMoi\LireMoiQuery;
use App\Identite\Application\Query\LireMoi\MoiDTO;
use App\Identite\Domain\Exception\JoueurException;
use App\Identite\Infrastructure\Http\Api\ChangerPseudo\ChangerPseudoApiController;
use App\Identite\Infrastructure\Http\Api\ChangerPseudo\ChangerPseudoCorps;
use App\Shared\Infrastructure\Http\JoueurAuthentifie;
use App\Tests\Helper\Bus\SpyCommandBus;
use App\Tests\Helper\Bus\StubQueryBus;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class ChangerPseudoApiControllerTest extends TestCase
{
    public function testEnvoieLaCommandePourLeJoueurDuJetonPuisRendLeJoueurAJour(): void
    {
        // Given le joueur 1, et une lecture « moi » programmee
        $id = ControlledUuidGenerator::identifiant(1);
        $commandes = new SpyCommandBus();
        $requetes = new StubQueryBus();
        $requetes->repondre(LireMoiQuery::class, new MoiDTO('Lea la boss', null));

        // When il change son pseudo
        $reponse = (new ChangerPseudoApiController($commandes, $requetes))(new JoueurAuthentifie($id, 'Lea'), new ChangerPseudoCorps('Lea la boss'));

        // Then la commande porte le joueur du jeton (jamais celui du corps) ; 200 avec le joueur a jour
        self::assertEquals([new ChangerPseudoCommand($id, 'Lea la boss')], $commandes->commandes());
        self::assertEquals([new LireMoiQuery($id)], $requetes->requetes());
        self::assertSame(200, $reponse->getStatusCode());
        self::assertSame('{"pseudo":"Lea la boss","salleCourante":null}', $reponse->getContent());
    }

    public function testLeRefusDuDomaineRemonteSansLecture(): void
    {
        $commandes = new SpyCommandBus();
        $commandes->echouer(JoueurException::pseudoInvalide());
        $requetes = new StubQueryBus();

        try {
            (new ChangerPseudoApiController($commandes, $requetes))(new JoueurAuthentifie(ControlledUuidGenerator::identifiant(1), 'Lea'), new ChangerPseudoCorps('a'));
            self::fail('PSEUDO_INVALIDE attendu.');
        } catch (JoueurException $exception) {
            self::assertSame('PSEUDO_INVALIDE', $exception->codeErreur());
        }
        self::assertSame([], $requetes->requetes());
    }
}
