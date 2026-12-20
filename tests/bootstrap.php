<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

if ((bool) $_SERVER['APP_DEBUG']) {
    umask(0000);
}

// En parallele (make test-fast), chaque processus a sa base `<base>_test<N>` (TEST_TOKEN, pose par
// ParaTest) : on la cree et on y applique les migrations. En serie, `make test` l'a deja fait
// (make db-test-prepare).
$jeton = $_SERVER['TEST_TOKEN'] ?? $_ENV['TEST_TOKEN'] ?? getenv('TEST_TOKEN');
if (is_string($jeton) && '' !== $jeton) {
    foreach ([
        ['doctrine:database:create', '--if-not-exists'],
        ['doctrine:migrations:migrate', '--allow-no-migration'],
    ] as $commande) {
        $code = 0;
        $sortie = [];
        exec(sprintf(
            '%s %s --env=test --no-interaction --quiet %s 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg(dirname(__DIR__).'/bin/console').' '.escapeshellarg($commande[0]),
            $commande[1],
        ), $sortie, $code);
        if (0 !== $code) {
            fwrite(STDERR, implode("\n", $sortie)."\n");
            exit(1);
        }
    }
}
