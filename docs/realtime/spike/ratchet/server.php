<?php
declare(strict_types=1);
require __DIR__.'/vendor/autoload.php';

use Ratchet\ConnectionInterface;
use Ratchet\Http\HttpServer;
use Ratchet\MessageComponentInterface;
use Ratchet\Server\IoServer;
use Ratchet\WebSocket\WsServer;

final class Salle implements MessageComponentInterface
{
    public \SplObjectStorage $clients;

    public function __construct()
    {
        $this->clients = new \SplObjectStorage();
    }

    public function onOpen(ConnectionInterface $conn): void
    {
        $this->clients->attach($conn);
    }

    public function onMessage(ConnectionInterface $from, $msg): void
    {
        if ('stats' === (string) $msg) {
            $from->send(json_encode(['connexions' => count($this->clients), 'mem' => memory_get_usage(true)]));

            return;
        }
        foreach ($this->clients as $client) {
            $client->send((string) $msg);
        }
    }

    public function onClose(ConnectionInterface $conn): void
    {
        $this->clients->detach($conn);
    }

    public function onError(ConnectionInterface $conn, \Exception $e): void
    {
        $conn->close();
    }
}

$salle = new Salle();
$serveur = IoServer::factory(new HttpServer(new WsServer($salle)), 2346, '0.0.0.0');
if ('1' === getenv('SIGTERM_PROPRE')) {
    $serveur->loop->addSignal(SIGTERM, static function () use ($serveur, $salle): void {
        foreach ($salle->clients as $client) {
            $client->close();
        }
        $serveur->loop->stop();
    });
}
$serveur->run();
