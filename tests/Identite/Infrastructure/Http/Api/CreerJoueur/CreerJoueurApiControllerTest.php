<?php

declare(strict_types=1);

namespace App\Tests\Identite\Infrastructure\Http\Api\CreerJoueur;

use App\Identite\Application\Command\CreerJoueur\CreerJoueurCommand;
use App\Identite\Application\Query\LireJoueurCree\JoueurCreeDTO;
use App\Identite\Application\Query\LireJoueurCree\LireJoueurCreeQuery;
use App\Identite\Domain\Exception\JoueurException;
use App\Identite\Infrastructure\Http\Api\CreerJoueur\CreerJoueurApiController;
use App\Identite\Infrastructure\Http\Api\CreerJoueur\CreerJoueurCorps;
use App\Tests\Helper\Bus\SpyCommandBus;
use App\Tests\Helper\Bus\StubQueryBus;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

/** Le controller seul, avec des doubles de bus : commande construite, statut, en-tetes, cles JSON. */
final class CreerJoueurApiControllerTest extends TestCase
{
    public function testEnvoieLaCommandePuisRendLeJoueurCreeAvecSonLocation(): void
    {
        // Given un generateur qui tire un identifiant connu et une lecture programmee
        $id = ControlledUuidGenerator::identifiant(1);
        $commandes = new SpyCommandBus();
        $requetes = new StubQueryBus();
        $requetes->repondre(LireJoueurCreeQuery::class, new JoueurCreeDTO($id, 'Léa', '2026-12-20T20:00:00+00:00'));
        $controller = new CreerJoueurApiController($commandes, $requetes, new ControlledUuidGenerator($id));

        // When on cree un joueur
        $reponse = $controller(new CreerJoueurCorps('Léa'));

        // Then la commande porte l'identifiant tire et le pseudo recu ; la reponse est 201 + Location + les trois cles
        self::assertEquals([new CreerJoueurCommand($id, 'Léa')], $commandes->commandes());
        self::assertEquals([new LireJoueurCreeQuery($id)], $requetes->requetes());
        self::assertSame(201, $reponse->getStatusCode());
        self::assertSame('/api/v1/moi', $reponse->headers->get('Location'));
        self::assertSame(['id', 'pseudo', 'expireLe'], array_keys($this->corps($reponse->getContent())));
    }

    public function testUnPseudoRefuseParLeDomaineRemonteSansLecture(): void
    {
        // Given un bus de commandes qui refuse le pseudo
        $commandes = new SpyCommandBus();
        $commandes->echouer(JoueurException::pseudoInvalide());
        $requetes = new StubQueryBus();
        $controller = new CreerJoueurApiController($commandes, $requetes, new ControlledUuidGenerator(ControlledUuidGenerator::identifiant(1)));

        // Then l'exception metier remonte (l'ecouteur d'erreurs en fera un 422) et aucune lecture n'est posee
        try {
            $controller(new CreerJoueurCorps('a'));
            self::fail('PSEUDO_INVALIDE attendu.');
        } catch (JoueurException $exception) {
            self::assertSame('PSEUDO_INVALIDE', $exception->codeErreur());
        }
        self::assertSame([], $requetes->requetes());
    }

    /** @return array<string, mixed> */
    private function corps(string|false $contenu): array
    {
        $decode = json_decode((string) $contenu, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($decode);

        /** @var array<string, mixed> $decode */
        return $decode;
    }
}
