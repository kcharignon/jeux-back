<?php
declare(strict_types=1);
require __DIR__.'/vendor/autoload.php';

use Workerman\Connection\TcpConnection;
use Workerman\Worker;

Worker::$pidFile = '/tmp/workerman.pid';
Worker::$logFile = '/tmp/workerman.log';
$ws = new Worker('websocket://0.0.0.0:2346');
$ws->count = 1;
$ws->onMessage = static function (TcpConnection $connexion, string $donnees) use ($ws): void {
    if ('stats' === $donnees) {
        $connexion->send(json_encode(['connexions' => count($ws->connections), 'mem' => memory_get_usage(true)]));

        return;
    }
    foreach ($ws->connections as $autre) {
        $autre->send($donnees);
    }
};
Worker::runAll();
