<?php

declare(strict_types=1);

namespace App\Tests\Shared\Domain;

use App\Shared\Infrastructure\Http\CodeErreur;
use PHPUnit\Framework\TestCase;

/** Une exception metier ne peut pas porter un code que l'API ne connait pas (elle rendrait une 500 « code inconnu »). */
final class CodesDesExceptionsMetierTest extends TestCase
{
    public function testChaqueCodeDeChaqueExceptionMetierEstUnCodeDeLApi(): void
    {
        // Given tous les fichiers *Exception.php des domaines
        $codesConnus = array_map(static fn (CodeErreur $code): string => $code->value, CodeErreur::cases());
        $fichiers = glob(__DIR__.'/../../../src/*/Domain/Exception/*Exception.php');
        self::assertNotEmpty($fichiers);

        // When on releve les codes passes a `new self('CODE')`
        $trouves = [];
        foreach ($fichiers as $fichier) {
            preg_match_all("/new self\\('([A-Z_]+)'\\)/", (string) file_get_contents($fichier), $correspondances);
            foreach ($correspondances[1] as $code) {
                $trouves[$code] = basename($fichier);
            }
        }

        // Then ils sont tous dans CodeErreur
        self::assertNotEmpty($trouves);
        foreach ($trouves as $code => $fichier) {
            self::assertContains($code, $codesConnus, sprintf('%s porte le code %s, absent de CodeErreur et du contrat.', $fichier, $code));
        }
    }
}
