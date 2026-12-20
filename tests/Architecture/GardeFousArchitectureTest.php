<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use App\Tests\Helper\Base\LanceurDeCommande;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Prouve que chaque regle d'architecture FAIT ECHOUER Deptrac quand on la viole (ADR 0008).
 * Chaque cas de fixtures/architecture/ viole UN interdit ; le cas `valide` prouve que
 * les regles n'interdisent pas ce qui est permis.
 */
final class GardeFousArchitectureTest extends TestCase
{
    private const RACINE = __DIR__.'/../..';
    private const COUCHES = 'deptrac.yaml';
    private const CONTEXTES = 'deptrac-contextes.yaml';

    /**
     * @return iterable<string, array{string, string, string}> cas => [dossier de fixtures, cible interdite, configuration]
     */
    public static function violations(): iterable
    {
        yield 'le domaine n\'utilise pas une bibliotheque' => ['domaine-vers-bibliotheque', 'Symfony\Component\Uid\Uuid', self::COUCHES];
        yield 'le domaine n\'utilise pas l\'application' => ['domaine-vers-application', 'CreerJoueurCommand', self::COUCHES];
        yield 'l\'application n\'utilise pas l\'infrastructure' => ['application-vers-infrastructure', 'JoueurPostgreSQLRepository', self::COUCHES];
        yield 'un handler de requete n\'appelle pas un repository' => ['query-handler-vers-repository', 'JoueurRepository', self::COUCHES];
        yield 'un handler de commande n\'appelle pas un loader' => ['command-handler-vers-loader', 'MoiLoader', self::COUCHES];
        yield 'un controller n\'injecte pas un repository' => ['controller-vers-repository', 'JoueurRepository', self::COUCHES];
        yield 'un controller n\'injecte pas un loader' => ['controller-vers-loader', 'MoiLoader', self::COUCHES];
        yield 'un controller n\'utilise pas un modele de domaine' => ['controller-vers-modele', 'Domain\Model\Joueur', self::COUCHES];
        yield 'shared ne contient aucune notion metier' => ['shared-vers-contexte', 'App\Identite\Domain\Model\Joueur', self::COUCHES];
        yield 'un test de handler n\'utilise pas l\'infrastructure' => ['test-handler-vers-noyau-et-infrastructure', 'JoueurPostgreSQLRepository', self::COUCHES];
        yield 'un test de handler n\'utilise pas la base' => ['test-handler-vers-base', 'Doctrine\ORM\EntityManagerInterface', self::COUCHES];
        yield 'rien dans src ne depend d\'un builder de test' => ['src-vers-test-helper', 'JoueurBuilder', self::COUCHES];
        yield 'un contexte n\'importe pas un autre contexte' => ['contexte-vers-contexte', 'App\Identite\Domain\Model\Joueur', self::CONTEXTES];
        yield 'seule l\'anti-corruption parle a un autre contexte' => ['contexte-vers-contexte-hors-acl', 'LireSalleCouranteQuery', self::CONTEXTES];
    }

    #[DataProvider('violations')]
    public function testUneViolationFaitEchouerDeptrac(string $cas, string $cible, string $configuration): void
    {
        // Given un petit code qui viole une regle
        // When on l'analyse avec les regles du projet
        $resultat = $this->analyser($cas, $configuration);

        // Then Deptrac echoue et nomme ce qui est interdit
        self::assertSame(1, $resultat['code'], $resultat['sortie']);
        self::assertStringContainsString('must not depend on', $resultat['sortie']);
        self::assertStringContainsString($cible, $resultat['sortie']);
    }

    #[DataProvider('configurations')]
    public function testCeQuiEstPermisPasseSansViolation(string $configuration): void
    {
        // Given un code qui respecte toutes les regles (dont l'anti-corruption entre contextes)
        // When on l'analyse
        $resultat = $this->analyser('valide', $configuration);

        // Then rien n'est refuse ni non couvert
        self::assertSame(0, $resultat['code'], $resultat['sortie']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function configurations(): iterable
    {
        yield 'couches' => [self::COUCHES];
        yield 'contextes' => [self::CONTEXTES];
    }

    /**
     * @return array{code: int, sortie: string}
     */
    private function analyser(string $cas, string $configuration): array
    {
        $racine = (string) realpath(self::RACINE);
        /** @var array{deptrac: array<string, mixed>} $config */
        $config = Yaml::parseFile($racine.'/'.$configuration);
        $config['deptrac']['paths'] = [$racine.'/fixtures/architecture/'.$cas];
        $config['deptrac']['exclude_files'] = [];

        $fichier = sys_get_temp_dir().'/deptrac-'.bin2hex(random_bytes(6)).'.yaml';
        file_put_contents($fichier, Yaml::dump($config, 8, 2));

        $options = ['--config-file='.$fichier, '--no-progress', '--no-cache'];
        if (self::COUCHES === $configuration) {
            // Tout code doit appartenir a une couche : une bibliotheque inconnue ne passe pas inapercue.
            $options[] = '--fail-on-uncovered';
        }

        try {
            return LanceurDeCommande::lancer([PHP_BINARY, $racine.'/vendor/bin/deptrac', 'analyse', ...$options], $racine);
        } finally {
            unlink($fichier);
        }
    }
}
