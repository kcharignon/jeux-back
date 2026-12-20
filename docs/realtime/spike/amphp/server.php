<?php
declare(strict_types=1);
require __DIR__.'/vendor/autoload.php';

use Amp\Http\Server\DefaultErrorHandler;
use Amp\Http\Server\Request;
use Amp\Http\Server\Response;
use Amp\Http\Server\SocketHttpServer;
use Amp\Websocket\Server\Rfc6455Acceptor;
use Amp\Websocket\Server\Websocket;
use Amp\Websocket\Server\WebsocketClientGateway;
use Amp\Websocket\Server\WebsocketClientHandler;
use Amp\Websocket\Server\WebsocketGateway;
use Amp\Websocket\WebsocketClient;
use Psr\Log\NullLogger;

use function Amp\trapSignal;

$logger = new NullLogger();
$serveur = SocketHttpServer::createForDirectAccess($logger, connectionLimit: 4000, connectionLimitPerIp: 4000);
$serveur->expose('0.0.0.0:2346');
$passerelle = new WebsocketClientGateway();
$gestionnaire = new class($passerelle) implements WebsocketClientHandler {
    public function __construct(private readonly WebsocketGateway $passerelle)
    {
    }

    public function handleClient(WebsocketClient $client, Request $request, Response $response): void
    {
        $this->passerelle->addClient($client);
        foreach ($client as $message) {
            $texte = $message->buffer();
            if ('stats' === $texte) {
                $client->sendText(json_encode(['connexions' => count($this->passerelle->getClients()), 'mem' => memory_get_usage(true)]));
                continue;
            }
            $this->passerelle->broadcastText($texte);
        }
    }
};
$websocket = new Websocket($serveur, $logger, new Rfc6455Acceptor(), $gestionnaire);
$serveur->start($websocket, new DefaultErrorHandler());
trapSignal([SIGINT, SIGTERM]);
$serveur->stop();
