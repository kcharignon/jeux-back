<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus;

use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\HandleTrait;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Base des deux bus : envoie le message, rend le resultat du handler, et deballe l'exception du handler
 * (Messenger l'enveloppe dans `HandlerFailedException`, le controller attend l'exception metier elle-meme).
 */
abstract class BusMessenger
{
    use HandleTrait;

    public function __construct(MessageBusInterface $bus)
    {
        $this->messageBus = $bus;
    }

    protected function executer(object $message): mixed
    {
        try {
            return $this->handle($message);
        } catch (HandlerFailedException $echec) {
            $causes = array_values($echec->getWrappedExceptions());

            throw 1 === count($causes) ? $causes[0] : $echec;
        }
    }
}
