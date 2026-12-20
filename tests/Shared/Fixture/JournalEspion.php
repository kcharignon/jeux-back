<?php

declare(strict_types=1);

namespace App\Tests\Shared\Fixture;

use Psr\Log\AbstractLogger;

/** Journal qui garde les niveaux recus : un test verifie qu'un defaut est bien signale. */
final class JournalEspion extends AbstractLogger
{
    /** @var list<string> */
    public array $niveaux = [];

    public function log($level, \Stringable|string $message, array $context = []): void
    {
        $this->niveaux[] = is_string($level) ? $level : '?';
    }
}
