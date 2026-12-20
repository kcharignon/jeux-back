<?php

declare(strict_types=1);

namespace App\Jeu\Application\Command\AppliquerAction;

use App\Shared\Application\Bus\CommandInterface;

/** `joueur` null : action systeme (`temps_ecoule`), emise par le serveur seul. `actionId` est la cle d'idempotence. */
final readonly class AppliquerActionCommand implements CommandInterface
{
    /** @param array<string, mixed> $donnees */
    public function __construct(
        public string $partieId,
        public string $actionId,
        public string $type,
        public ?string $joueur,
        public array $donnees = [],
    ) {
    }
}
