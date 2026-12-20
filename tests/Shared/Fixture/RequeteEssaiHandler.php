<?php

declare(strict_types=1);

namespace App\Tests\Shared\Fixture;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** Handler d'essai du bus de lecture (enregistre seulement en test, config/services.yaml). */
#[AsMessageHandler(bus: 'query.bus')]
final readonly class RequeteEssaiHandler
{
    public function __invoke(RequeteEssai $requete): string
    {
        if ('echouer' === $requete->mode) {
            throw ExempleException::pleine();
        }

        return 'lu';
    }
}
