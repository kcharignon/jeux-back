<?php
// Que se passe-t-il si PostgreSQL coupe la connexion d'un processus long (redemarrage, pg_terminate_backend) ? spike JB-002
declare(strict_types=1);
require '/app/vendor/autoload.php';

use Doctrine\DBAL\DriverManager;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;

(new Dotenv())->bootEnv('/app/.env');
$noyau = new App\Kernel('prod', false);
$noyau->boot();
$appeler = static function (string $methode, string $uri, ?array $corps = null, array $entetes = []) use ($noyau): int {
    static $n = 10;
    $requete = Request::create($uri, $methode, [], [], [], ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '203.0.113.'.(++$n)] + $entetes, null === $corps ? null : json_encode($corps));
    try {
        $reponse = $noyau->handle($requete, catch: false);
    } catch (Throwable $e) {
        echo '   exception : ', $e::class, "\n";
        $noyau->terminate($requete, new Symfony\Component\HttpFoundation\Response('', 500));

        return 500;
    }
    $noyau->terminate($requete, $reponse);

    return $reponse->getStatusCode();
};
$json = $noyau->handle(Request::create('/api/v1/joueurs', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '203.0.113.5'], '{"pseudo":"SpikeCoupure"}'))->getContent();
$bearer = ['HTTP_AUTHORIZATION' => 'Bearer '.json_decode((string) $json, true)['id']];
echo "avant coupure          : GET /moi -> ", $appeler('GET', '/api/v1/moi', null, $bearer), "\n";

$connexion = $noyau->getContainer()->get('doctrine.dbal.default_connection');
$pid = $connexion->fetchOne('SELECT pg_backend_pid()');
$autre = DriverManager::getConnection($connexion->getParams());
$autre->executeQuery('SELECT pg_terminate_backend(?)', [$pid]);
echo "connexion du processus coupee par PostgreSQL (pid $pid)\n";
for ($i = 1; $i <= 3; ++$i) {
    echo "apres coupure, essai $i : GET /moi -> ", $appeler('GET', '/api/v1/moi', null, $bearer), "\n";
}
$connexion->executeStatement("DELETE FROM joueur WHERE pseudo = 'SpikeCoupure'");
