<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use App\Tests\Helper\Base\LanceurDeCommande;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Prouve que le cliquet de couverture refuse une baisse et ne descend jamais le seuil.
 */
final class CouvertureCliquetTest extends TestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/cliquet-'.bin2hex(random_bytes(6));
        mkdir($this->dossier);
    }

    protected function tearDown(): void
    {
        foreach (self::fichiersDe($this->dossier) as $fichier) {
            unlink($fichier);
        }
        rmdir($this->dossier);
    }

    /**
     * @return list<string>
     */
    private static function fichiersDe(string $dossier): array
    {
        $fichiers = glob($dossier.'/*');

        return false === $fichiers ? [] : $fichiers;
    }

    /**
     * @return iterable<string, array{int, int, string, bool, int, string}> instructions, couvertes, seuil, relever, code attendu, seuil final
     */
    public static function scenarios(): iterable
    {
        yield 'sous le seuil : echec' => [100, 79, '80.00', false, 1, '80.00'];
        yield 'au seuil : succes' => [100, 80, '80.00', false, 0, '80.00'];
        yield 'au dessus du seuil sans relever : le seuil reste' => [100, 90, '80.00', false, 0, '80.00'];
        yield 'au dessus du seuil avec relever : il monte' => [100, 90, '80.00', true, 0, '90.00'];
        yield 'relever ne baisse jamais' => [100, 80, '80.00', true, 0, '80.00'];
        yield 'rien a mesurer : le seuil ne bouge pas' => [0, 0, '0.00', true, 0, '0.00'];
    }

    #[DataProvider('scenarios')]
    public function testLeSeuilNeBaisseJamais(int $instructions, int $couvertes, string $seuil, bool $relever, int $codeAttendu, string $seuilFinal): void
    {
        // Given un rapport clover et un seuil versionne
        file_put_contents($this->dossier.'/clover.xml', sprintf(
            '<?xml version="1.0"?><coverage><project><metrics statements="%d" coveredstatements="%d"/></project></coverage>',
            $instructions,
            $couvertes,
        ));
        file_put_contents($this->dossier.'/minimum.txt', $seuil."\n");

        // When on lance le cliquet
        $commande = [PHP_BINARY, __DIR__.'/../../bin/couverture-cliquet', $this->dossier.'/clover.xml', '--minimum='.$this->dossier.'/minimum.txt'];
        if ($relever) {
            $commande[] = '--relever';
        }
        $resultat = LanceurDeCommande::lancer($commande, $this->dossier);

        // Then le code de sortie est celui attendu et le seuil n'a jamais baisse
        self::assertSame($codeAttendu, $resultat['code'], $resultat['sortie']);
        self::assertSame($seuilFinal, trim((string) file_get_contents($this->dossier.'/minimum.txt')));
    }
}
