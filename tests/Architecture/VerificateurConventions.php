<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

/**
 * Conventions de code que ni PHPStan ni Deptrac ne voient (ADR 0002, 0008) :
 *
 * - tout handler (commande ou requete) et tout controller a son test ;
 * - un handler de requete s'enregistre sur le bus de lecture (`bus: 'query.bus'`) et un handler de
 *   commande sur le bus par defaut ;
 * - une requete a exactement un handler, et un handler une requete ;
 * - un test de persistance (DatabaseTestCase) vit seulement dans tests/{Contexte}/OutputAdapter/.
 *
 * Analyse textuelle : rien n'est charge ni execute.
 */
final class VerificateurConventions
{
    /**
     * @return list<string> les ecarts, vide si tout est conforme
     */
    public static function verifier(string $dossierSrc, string $dossierTests): array
    {
        $ecarts = [];

        foreach (self::fichiers($dossierSrc, '#/Application/Query/(?<cas>[^/]+)/(?<nom>[A-Za-z]+)QueryHandler\.php$#') as $fichier => $_) {
            $ecarts = [...$ecarts, ...self::verifierHandlerRequete($dossierSrc, $dossierTests, $fichier)];
        }
        foreach (self::fichiers($dossierSrc, '#/Application/Query/(?<cas>[^/]+)/(?<nom>[A-Za-z]+)Query\.php$#') as $fichier => $_) {
            $handler = substr($fichier, 0, -strlen('Query.php')).'QueryHandler.php';
            if (!is_file($handler)) {
                $ecarts[] = sprintf('La requete %s n\'a pas de handler (%s).', self::relatif($dossierSrc, $fichier), self::relatif($dossierSrc, $handler));
            }
        }
        foreach (self::fichiers($dossierSrc, '#/Application/Command/(?<cas>[^/]+)/(?<nom>[A-Za-z]+)Handler\.php$#') as $fichier => $_) {
            $ecarts = [...$ecarts, ...self::verifierHandlerCommande($dossierSrc, $dossierTests, $fichier)];
        }
        foreach (self::fichiers($dossierSrc, '#/Infrastructure/Http/Api/[^/]+/[A-Za-z]+ApiController\.php$#') as $fichier => $_) {
            $ecarts = [...$ecarts, ...self::exigerTest($dossierSrc, $dossierTests, $fichier, 'Le controller')];
        }
        foreach (self::fichiers($dossierTests, '#Test\.php$#') as $fichier => $_) {
            if (str_contains(self::contenu($fichier), 'DatabaseTestCase')
                && !str_contains($fichier, '/OutputAdapter/')
                && !str_contains($fichier, '/Helper/')
            ) {
                $ecarts[] = sprintf('Le test %s utilise la base : la persistance se teste seulement dans tests/{Contexte}/OutputAdapter/.', self::relatif($dossierTests, $fichier));
            }
        }

        sort($ecarts);

        return $ecarts;
    }

    /**
     * @return list<string>
     */
    private static function verifierHandlerRequete(string $dossierSrc, string $dossierTests, string $fichier): array
    {
        $ecarts = self::exigerTest($dossierSrc, $dossierTests, $fichier, 'Le handler de requete');
        if (1 !== preg_match("#\\#\\[AsMessageHandler\\(\\s*bus:\\s*'query\\.bus'#", self::contenu($fichier))) {
            $ecarts[] = sprintf("Le handler de requete %s doit porter #[AsMessageHandler(bus: 'query.bus')].", self::relatif($dossierSrc, $fichier));
        }
        $requete = substr($fichier, 0, -strlen('QueryHandler.php')).'Query.php';
        if (!is_file($requete)) {
            $ecarts[] = sprintf('Le handler %s n\'a pas de requete (%s).', self::relatif($dossierSrc, $fichier), self::relatif($dossierSrc, $requete));
        }

        return $ecarts;
    }

    /**
     * @return list<string>
     */
    private static function verifierHandlerCommande(string $dossierSrc, string $dossierTests, string $fichier): array
    {
        $ecarts = self::exigerTest($dossierSrc, $dossierTests, $fichier, 'Le handler de commande');
        $contenu = self::contenu($fichier);
        if (1 !== preg_match('#\#\[AsMessageHandler#', $contenu) || 1 === preg_match("#bus:\\s*'query\\.bus'#", $contenu)) {
            $ecarts[] = sprintf('Le handler de commande %s doit porter #[AsMessageHandler] sur le bus de commandes.', self::relatif($dossierSrc, $fichier));
        }

        return $ecarts;
    }

    /**
     * @return list<string>
     */
    private static function exigerTest(string $dossierSrc, string $dossierTests, string $fichier, string $sujet): array
    {
        $relatif = self::relatif($dossierSrc, $fichier);
        $test = $dossierTests.'/'.substr($relatif, 0, -strlen('.php')).'Test.php';

        return is_file($test) ? [] : [sprintf('%s %s n\'a pas de test (%s).', $sujet, $relatif, self::relatif($dossierTests, $test))];
    }

    /**
     * @return iterable<string, true> chemin => vrai, pour les fichiers dont le chemin correspond au motif
     */
    private static function fichiers(string $dossier, string $motif): iterable
    {
        if (!is_dir($dossier)) {
            return;
        }
        $iterateur = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dossier, \FilesystemIterator::SKIP_DOTS));
        /** @var \SplFileInfo $fichier */
        foreach ($iterateur as $fichier) {
            $chemin = str_replace('\\', '/', $fichier->getPathname());
            if ($fichier->isFile() && 1 === preg_match($motif, $chemin)) {
                yield $chemin => true;
            }
        }
    }

    private static function contenu(string $fichier): string
    {
        return (string) file_get_contents($fichier);
    }

    private static function relatif(string $racine, string $fichier): string
    {
        return ltrim(substr($fichier, strlen($racine)), '/');
    }
}
