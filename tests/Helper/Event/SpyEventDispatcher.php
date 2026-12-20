<?php

declare(strict_types=1);

namespace App\Tests\Helper\Event;

use App\Shared\Domain\Interface\EventDispatcher;

/** Garde les evenements publies, dans l'ordre, pour que le test les inspecte. */
final class SpyEventDispatcher implements EventDispatcher
{
    /** @var list<object> */
    private array $evenements = [];

    public function dispatch(object $evenement): void
    {
        $this->evenements[] = $evenement;
    }

    /** @return list<object> */
    public function evenements(): array
    {
        return $this->evenements;
    }
}
