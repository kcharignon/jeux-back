<?php

declare(strict_types=1);

namespace App\Tests\Helper\Bus;

use App\Shared\Application\Bus\CommandBusInterface;
use App\Shared\Application\Bus\CommandInterface;

/**
 * Double du bus de commandes pour tester un controller : garde les commandes recues, rend le resultat programme
 * (`repondre()`) ou leve l'exception programmee (`echouer()`).
 */
final class SpyCommandBus implements CommandBusInterface
{
    /** @var list<CommandInterface> */
    private array $commandes = [];
    private mixed $resultat = null;
    private ?\Throwable $echec = null;

    public function repondre(mixed $resultat): void
    {
        $this->resultat = $resultat;
    }

    public function echouer(\Throwable $echec): void
    {
        $this->echec = $echec;
    }

    public function dispatch(CommandInterface $commande): mixed
    {
        $this->commandes[] = $commande;
        if (null !== $this->echec) {
            throw $this->echec;
        }

        return $this->resultat;
    }

    /** @return list<CommandInterface> */
    public function commandes(): array
    {
        return $this->commandes;
    }
}
