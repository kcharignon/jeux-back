<?php

declare(strict_types=1);

namespace App\Tests\Identite\Application\Command\CreerJoueur;

use App\Identite\Application\Command\CreerJoueur\CreerJoueurCommand;
use App\Identite\Application\Command\CreerJoueur\CreerJoueurHandler;
use App\Identite\Domain\Exception\JoueurException;
use App\Tests\Helper\Clock\FrozenClock;
use App\Tests\Helper\InMemoryRepository\JoueurInMemoryRepository;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class CreerJoueurHandlerTest extends TestCase
{
    public function testCreeEtEnregistreUnJoueurQuiVitHuitHeures(): void
    {
        // Given une horloge figee a midi et un depot vide
        $joueurs = new JoueurInMemoryRepository();
        $handler = new CreerJoueurHandler($joueurs, new FrozenClock('2026-12-20T12:00:00+00:00'));
        $id = ControlledUuidGenerator::identifiant(7);

        // When on cree « Léa » avec des espaces autour
        $handler(new CreerJoueurCommand($id, '  Léa '));

        // Then le joueur est enregistre avec son pseudo normalise et une expiration a 20 h
        $joueur = $joueurs->lire($id);
        self::assertNotNull($joueur);
        self::assertSame('Léa', $joueur->pseudo()->valeur());
        self::assertSame('2026-12-20T20:00:00+00:00', $joueur->expireLe()->format(\DATE_ATOM));
    }

    public function testUnPseudoInvalideNEnregistreRien(): void
    {
        // Given un depot vide
        $joueurs = new JoueurInMemoryRepository();
        $handler = new CreerJoueurHandler($joueurs, new FrozenClock());

        // When on cree un joueur sans pseudo valide
        try {
            $handler(new CreerJoueurCommand(ControlledUuidGenerator::identifiant(1), 'a'));
            self::fail('PSEUDO_INVALIDE attendu.');
        } catch (JoueurException $exception) {
            // Then le refus porte son code et rien n'est enregistre
            self::assertSame('PSEUDO_INVALIDE', $exception->codeErreur());
        }
        self::assertSame(0, $joueurs->nombreDEnregistrements());
    }
}
