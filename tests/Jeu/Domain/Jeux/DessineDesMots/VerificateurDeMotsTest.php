<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Domain\Jeux\DessineDesMots;

use App\Jeu\Domain\Jeux\DessineDesMots\VerificateurDeMots;
use PHPUnit\Framework\TestCase;

final class VerificateurDeMotsTest extends TestCase
{
    public function testLeVraiFichierEstConforme(): void
    {
        // Given le fichier du depot
        $mots = json_decode((string) file_get_contents(__DIR__.'/../../../../../data/dessine-des-mots/mots.json'), true, 8, JSON_THROW_ON_ERROR);

        // Then 20 000 mots, aucun probleme
        self::assertSame([], VerificateurDeMots::verifier($mots, 20_000));
    }

    public function testUneListeCorrecteEstAcceptee(): void
    {
        self::assertSame([], VerificateurDeMots::verifier([['mot' => 'jet-ski', 'poids' => 1], ['mot' => 'élève', 'poids' => 7]], 2));
    }

    public function testLeNombreAttenduEstVerifie(): void
    {
        self::assertSame(['1 mots au lieu de 2 attendus.'], VerificateurDeMots::verifier([['mot' => 'chat', 'poids' => 1]], 2));
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function casInvalides(): iterable
    {
        yield 'pas un tableau' => ['chat', 'tableau JSON'];
        yield 'objet au lieu de liste' => [['a' => ['mot' => 'chat', 'poids' => 1]], 'tableau JSON'];
        yield 'entree sans poids' => [[['mot' => 'chat']], 'attendu un objet'];
        yield 'majuscule' => [[['mot' => 'Chat', 'poids' => 1]], 'mot invalide'];
        yield 'espace' => [[['mot' => 'jet ski', 'poids' => 1]], 'mot invalide'];
        yield 'apostrophe' => [[['mot' => "l'eau", 'poids' => 1]], 'mot invalide'];
        yield 'chiffre' => [[['mot' => 'cinq5', 'poids' => 1]], 'mot invalide'];
        yield 'trait d\'union en bout' => [[['mot' => '-chat', 'poids' => 1]], 'mot invalide'];
        yield 'mot pas un texte' => [[['mot' => 12, 'poids' => 1]], 'pas un texte'];
        yield 'trop court' => [[['mot' => 'a', 'poids' => 1]], 'lettres'];
        yield 'trop long' => [[['mot' => str_repeat('a', 26), 'poids' => 1]], 'lettres'];
        yield 'poids nul' => [[['mot' => 'chat', 'poids' => 0]], 'poids invalide'];
        yield 'poids texte' => [[['mot' => 'chat', 'poids' => '1']], 'poids invalide'];
        yield 'doublon sans accent' => [[['mot' => 'élève', 'poids' => 1], ['mot' => 'eleve', 'poids' => 1]], 'meme mot'];
        yield 'doublon sans trait d\'union' => [[['mot' => 'jet-ski', 'poids' => 1], ['mot' => 'jetski', 'poids' => 1]], 'meme mot'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('casInvalides')]
    public function testUnFichierFauxEstRefuseAvecUnMessageClair(mixed $mots, string $extrait): void
    {
        $erreurs = VerificateurDeMots::verifier($mots, is_array($mots) ? count($mots) : 1);

        self::assertNotSame([], $erreurs);
        self::assertStringContainsString($extrait, $erreurs[0]);
    }

    public function testSeuleLaPremiereVingtaineDErreursEstRendue(): void
    {
        $mots = array_map(static fn (int $i): array => ['mot' => 'X'.$i, 'poids' => 1], range(1, 50));

        self::assertCount(20, VerificateurDeMots::verifier($mots, 50));
    }
}
