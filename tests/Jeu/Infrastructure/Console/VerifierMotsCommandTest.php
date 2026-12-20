<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Infrastructure\Console;

use App\Jeu\Infrastructure\Console\VerifierMotsCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class VerifierMotsCommandTest extends TestCase
{
    private string $dossier = '';

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/mots-'.bin2hex(random_bytes(4));
        mkdir($this->dossier);
    }

    protected function tearDown(): void
    {
        foreach (new \DirectoryIterator($this->dossier) as $element) {
            if ($element->isFile()) {
                unlink($element->getPathname());
            }
        }
        rmdir($this->dossier);
    }

    public function testLeVraiFichierPasseParDefaut(): void
    {
        $testeur = new CommandTester(new VerifierMotsCommand(__DIR__.'/../../../../data/dessine-des-mots/mots.json'));

        self::assertSame(0, $testeur->execute([]));
        self::assertStringContainsString('20000 mots verifies', $testeur->getDisplay());
    }

    public function testUnFichierFauxEchoueEtLesProblemesSontLus(): void
    {
        $testeur = new CommandTester(new VerifierMotsCommand($this->ecrire('[{"mot":"Chat","poids":1}]')));

        self::assertSame(1, $testeur->execute(['--attendu' => '1']));
        self::assertStringContainsString('mot invalide', $testeur->getDisplay());
    }

    public function testLeNombreAttenduSePasseEnOption(): void
    {
        $fichier = $this->ecrire('[{"mot":"chat","poids":1},{"mot":"chien","poids":1}]');
        $testeur = new CommandTester(new VerifierMotsCommand($fichier));

        self::assertSame(1, $testeur->execute([]));
        self::assertStringContainsString('2 mots au lieu de 20000 attendus', $testeur->getDisplay());
        self::assertSame(0, $testeur->execute(['--attendu' => '2']));
    }

    public function testUnJsonIllisibleOuUnFichierAbsentEchoue(): void
    {
        $testeur = new CommandTester(new VerifierMotsCommand($this->ecrire('[{"mot":')));
        self::assertSame(1, $testeur->execute([]));
        self::assertStringContainsString('pas du JSON valide', $testeur->getDisplay());

        self::assertSame(2, $testeur->execute(['--fichier' => $this->dossier.'/absent.json']));
        self::assertSame(2, $testeur->execute(['--attendu' => 'beaucoup']));
    }

    private function ecrire(string $contenu): string
    {
        $fichier = $this->dossier.'/mots.json';
        file_put_contents($fichier, $contenu);

        return $fichier;
    }
}
