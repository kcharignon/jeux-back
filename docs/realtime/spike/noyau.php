<?php
// Cout memoire d'un processus long qui porte le noyau Symfony (prod) et sa connexion a la base : spike JB-002.
declare(strict_types=1);
require '/app/vendor/autoload.php';

use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;

function pss(): float
{
    preg_match('/^Pss:\s+(\d+) kB/m', (string) file_get_contents('/proc/self/smaps_rollup'), $m);

    return round(((int) $m[1]) / 1024, 1);
}

(new Dotenv())->bootEnv('/app/.env');
echo json_encode(['etape' => 'php seul', 'pss_mo' => pss()]), "\n";
$noyau = new App\Kernel('prod', false);
$noyau->boot();
echo json_encode(['etape' => 'noyau demarre', 'pss_mo' => pss(), 'memoire_php_mo' => round(memory_get_usage(true) / 1048576, 1)]), "\n";

$adresse = 1;
$appeler = static function (string $methode, string $uri, ?array $corps = null, array $entetes = []) use ($noyau, &$adresse): array {
    $requete = Request::create($uri, $methode, [], [], [], ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '203.0.113.'.$adresse] + $entetes, null === $corps ? null : json_encode($corps));
    $reponse = $noyau->handle($requete);
    $noyau->terminate($requete, $reponse);

    return [$reponse->getStatusCode(), (string) $reponse->getContent()];
};

$creer = static function () use ($appeler): array {
    [, $json] = $appeler('POST', '/api/v1/joueurs', ['pseudo' => 'Spike']);

    return ['HTTP_AUTHORIZATION' => 'Bearer '.json_decode($json, true)['id']];
};
$bearer = $creer();
$appeler('GET', '/api/v1/moi', null, $bearer);
echo json_encode(['etape' => 'apres 1ere requete (connexion base ouverte)', 'pss_mo' => pss(), 'memoire_php_mo' => round(memory_get_usage(true) / 1048576, 1)]), "\n";

$n = 3000;
$t0 = microtime(true);
$avant = memory_get_usage();
for ($i = 0; $i < $n; ++$i) {
    if (0 === $i % 40) {
        $adresse = 2 + intdiv($i, 40) % 250;
        $bearer = $creer();
    }
    [$statut] = $appeler('GET', '/api/v1/moi', null, $bearer);
    if (200 !== $statut) {
        echo "statut inattendu $statut\n";
        exit(1);
    }
    gc_collect_cycles();
}
$duree = microtime(true) - $t0;
echo json_encode([
    'etape' => "apres $n requetes GET /moi (securite, bus, SQL)", 'pss_mo' => pss(), 'memoire_php_mo' => round(memory_get_usage(true) / 1048576, 1),
    'croissance_php_ko' => round((memory_get_usage() - $avant) / 1024, 1), 'ms_par_requete' => round($duree * 1000 / $n, 2),
]), "\n";
$noyau->getContainer()->get('doctrine.dbal.default_connection')->executeStatement("DELETE FROM joueur WHERE pseudo = 'Spike'");
