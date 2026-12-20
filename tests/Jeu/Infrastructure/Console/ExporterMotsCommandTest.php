<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Infrastructure\Console;

use App\Jeu\Infrastructure\Console\ExporterMotsCommand;
use App\Tests\Helper\Jeu\ChoixDeMotsEnMemoire;
use App\Tests\Helper\Jeu\DictionnaireEnMemoire;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class ExporterMotsCommandTest extends TestCase
{
    private string $dossier = '';

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/export-'.bin2hex(random_bytes(4));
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

    public function testEcritLesPoidsCourantsDansLOrdreEtLaFormeDuFichier(): void
    {
        // Given « chat » choisi deux fois et « élève » une fois
        $choix = new ChoixDeMotsEnMemoire();
        $dictionnaire = new DictionnaireEnMemoire(['chat' => 1, 'jet-ski' => 1, 'élève' => 3], $choix);
        $choix->incrementer('chat');
        $choix->incrementer('chat');
        $choix->incrementer('élève');
        $fichier = $this->dossier.'/mots.json';

        // When on exporte
        $statut = (new CommandTester(new ExporterMotsCommand($dictionnaire, $choix, $fichier)))->execute([]);

        // Then une entree par ligne, accents conserves, poids = fichier + choix ; les compteurs restent
        self::assertSame(0, $statut);
        self::assertSame("[\n{\"mot\":\"chat\",\"poids\":3},\n{\"mot\":\"jet-ski\",\"poids\":1},\n{\"mot\":\"élève\",\"poids\":4}\n]\n", file_get_contents($fichier));
        self::assertSame(['chat' => 2, 'élève' => 1], $choix->compteurs());
        self::assertFileDoesNotExist($fichier.'.tmp');
    }

    public function testSolderRemetLesCompteursAZeroApresLEcriture(): void
    {
        $choix = new ChoixDeMotsEnMemoire();
        $choix->incrementer('chat');
        $testeur = new CommandTester(new ExporterMotsCommand(new DictionnaireEnMemoire(['chat' => 1], $choix), $choix, $this->dossier.'/mots.json'));

        $testeur->execute(['--solder' => true]);

        self::assertStringContainsString('1 compteur(s) remis a zero', $testeur->getDisplay());
        self::assertSame([], $choix->compteurs());
        self::assertSame("[\n{\"mot\":\"chat\",\"poids\":2}\n]\n", file_get_contents($this->dossier.'/mots.json'));
    }

    public function testLeFichierDeDestinationSePasseEnOptionEtUnVideEstRefuse(): void
    {
        $choix = new ChoixDeMotsEnMemoire();
        $testeur = new CommandTester(new ExporterMotsCommand(new DictionnaireEnMemoire(['chat' => 1], $choix), $choix, $this->dossier.'/defaut.json'));

        self::assertSame(0, $testeur->execute(['--fichier' => $this->dossier.'/autre.json']));
        self::assertFileExists($this->dossier.'/autre.json');
        self::assertFileDoesNotExist($this->dossier.'/defaut.json');
        self::assertSame(2, $testeur->execute(['--fichier' => '']));
    }
}
