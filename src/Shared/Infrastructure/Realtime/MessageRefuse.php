<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Realtime;

/** Un message du client que le protocole refuse : le `erreur` est celui du message `error` (ou de la fermeture avant `hello`). */
final class MessageRefuse extends \RuntimeException
{
    public function __construct(public readonly string $erreur, public readonly ?string $id = null)
    {
        parent::__construct($erreur);
    }
}
