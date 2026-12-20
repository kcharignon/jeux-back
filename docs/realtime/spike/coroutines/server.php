<?php
// Deux messages arrivent ensemble ; chaque gestionnaire fait un appel BLOQUANT de 0,5 s (comme une requete SQL lente).
// Si le total fait 0,5 s, les gestionnaires s'entrelacent (coroutines) ; s'il fait 1 s, ils passent l'un apres l'autre.
declare(strict_types=1);

$coroutines = '1' === getenv('COROUTINES');
$serveur = new Swoole\WebSocket\Server('0.0.0.0', 2346);
$options = ['worker_num' => 1, 'enable_coroutine' => $coroutines, 'log_level' => 4];
if ('1' === getenv('HOOK')) {
    $options['hook_flags'] = SWOOLE_HOOK_ALL;
}
$serveur->set($options);
$serveur->on('message', static function ($serveur, $trame): void {
    $t0 = microtime(true);
    usleep(500000); // appel bloquant
    $serveur->push($trame->fd, sprintf('%.2f', microtime(true) - $t0));
});
$serveur->start();
