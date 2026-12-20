<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Http;

use App\Shared\Infrastructure\Http\CodeErreur;
use PHPUnit\Framework\TestCase;

/** Le contrat partage avec le front et le code disent la meme chose. */
final class CodeErreurTest extends TestCase
{
    public function testLesCodesSontExactementCeuxDuSchemaCodeErreurDuContrat(): void
    {
        // Given le contrat commite
        $contrat = json_decode((string) file_get_contents(__DIR__.'/../../../../docs/api/openapi.json'), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($contrat);
        $composants = $contrat['components'] ?? null;
        self::assertIsArray($composants);
        $schemas = $composants['schemas'] ?? null;
        self::assertIsArray($schemas);
        $schemaCode = $schemas['CodeErreur'] ?? null;
        self::assertIsArray($schemaCode);

        // When on liste les cas de l'enumeration
        $codes = array_map(static fn (CodeErreur $code): string => $code->value, CodeErreur::cases());

        // Then ce sont les memes codes, dans le meme ordre
        self::assertSame($schemaCode['enum'] ?? null, $codes);
    }

    public function testChaqueCodeAUnStatutConformeAuContrat(): void
    {
        // Then les statuts sont ceux que le contrat annonce pour chaque code
        self::assertSame(
            [
                'REQUETE_INVALIDE' => 400,
                'PSEUDO_INVALIDE' => 422,
                'NON_AUTHENTIFIE' => 401,
                'PAS_DANS_LA_SALLE' => 403,
                'SALLE_INTROUVABLE' => 404,
                'SALLE_PLEINE' => 409,
                'PSEUDO_DEJA_PRIS' => 409,
                'PAS_HOTE' => 403,
                'PARTIE_EN_COURS' => 409,
                'PARTIE_INTROUVABLE' => 404,
                'JEU_INCONNU' => 404,
                'NOMBRE_DE_JOUEURS_INVALIDE' => 422,
                'ACTION_ILLEGALE' => 422,
                'PAS_DEVINEUR' => 403,
                'PARTIE_TERMINEE' => 409,
                'TROP_DE_REQUETES' => 429,
                'ERREUR_INTERNE' => 500,
            ],
            array_combine(
                array_map(static fn (CodeErreur $code): string => $code->value, CodeErreur::cases()),
                array_map(static fn (CodeErreur $code): int => $code->statut(), CodeErreur::cases()),
            ),
        );
    }
}
