<?php
declare(strict_types=1);

$serveur = new OpenSwoole\WebSocket\Server('0.0.0.0', 2346);
$serveur->set(['worker_num' => 1, 'max_connection' => 4096, 'log_level' => 4]);
$serveur->on('message', static function ($serveur, $trame): void {
    if ('stats' === $trame->data) {
        $n = 0;
        foreach ($serveur->connections as $fd) {
            if ($serveur->isEstablished($fd)) {
                ++$n;
            }
        }
        $serveur->push($trame->fd, json_encode(['connexions' => $n, 'mem' => memory_get_usage(true)]));

        return;
    }
    foreach ($serveur->connections as $fd) {
        if ($serveur->isEstablished($fd)) {
            $serveur->push($fd, $trame->data);
        }
    }
});
$serveur->start();
