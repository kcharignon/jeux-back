<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Prouve que VerificateurConventions voit chaque ecart, et que le depot est conforme.
 */
final class ConventionsTest extends TestCase
{
    private const RACINE = __DIR__.'/../..';
    private const FIXTURES = __DIR__.'/../../fixtures/architecture';

    public function testLeDepotRespecteLesConventions(): void
    {
        // Given le code et les tests du depot
        // When on verifie les conventions
        $ecarts = VerificateurConventions::verifier(self::RACINE.'/src', self::RACINE.'/tests');

        // Then il n'y a aucun ecart
        self::assertSame([], $ecarts);
    }

    public function testUnCodeConformeNeDonneAucunEcart(): void
    {
        // Given un petit depot conforme
        // When on le verifie
        $ecarts = VerificateurConventions::verifier(self::FIXTURES.'/conventions-valide/src', self::FIXTURES.'/conventions-valide/tests');

        // Then rien n'est signale
        self::assertSame([], $ecarts);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function ecarts(): iterable
    {
        yield 'un handler de requete sans test' => ['conventions-handler-requete-sans-test', "Le handler de requete Identite/Application/Query/LireMoi/LireMoiQueryHandler.php n'a pas de test"];
        yield 'un handler de commande sans test' => ['conventions-handler-commande-sans-test', "Le handler de commande Identite/Application/Command/CreerJoueur/CreerJoueurHandler.php n'a pas de test"];
        yield 'un controller sans test' => ['conventions-controller-sans-test', "Le controller Identite/Infrastructure/Http/Api/LireMoi/LireMoiApiController.php n'a pas de test"];
        yield 'une requete sur le bus de commandes' => ['conventions-requete-sur-le-bus-de-commandes', "doit porter #[AsMessageHandler(bus: 'query.bus')]"];
        yield 'une requete sans handler' => ['conventions-requete-sans-handler', "n'a pas de handler"];
        yield 'un test de base hors OutputAdapter' => ['conventions-base-hors-output-adapter', 'la persistance se teste seulement dans tests/{Contexte}/OutputAdapter/'];
    }

    #[DataProvider('ecarts')]
    public function testUnEcartEstSignale(string $cas, string $attendu): void
    {
        // Given un depot qui viole une convention
        $dossier = self::FIXTURES.'/'.$cas;

        // When on le verifie
        $ecarts = VerificateurConventions::verifier($dossier.'/src', $dossier.'/tests');

        // Then l'ecart est nomme
        self::assertNotSame([], $ecarts);
        self::assertStringContainsString($attendu, implode("\n", $ecarts));
    }
}
