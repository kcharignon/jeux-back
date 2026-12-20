<?php

declare(strict_types=1);

namespace App\Tests\Shared\Fixture;

use Doctrine\DBAL\Connection;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Handler d'essai du bus de commandes (enregistre seulement en test, config/services.yaml).
 * `ecrire` cree une table temporaire puis rend un resultat ; `echouer` la cree puis leve : la transaction du bus
 * doit alors annuler la creation (en PostgreSQL le DDL est transactionnel, c'est la preuve).
 */
#[AsMessageHandler]
final readonly class CommandeEssaiHandler
{
    public function __construct(private Connection $connexion)
    {
    }

    public function __invoke(CommandeEssai $commande): string
    {
        $this->connexion->executeStatement('CREATE TEMPORARY TABLE essai_bus (valeur integer)');
        if ('echouer' === $commande->mode) {
            throw ExempleException::pleine();
        }

        return 'ecrit';
    }
}
