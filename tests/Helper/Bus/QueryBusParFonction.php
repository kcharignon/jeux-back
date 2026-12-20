<?php

declare(strict_types=1);

namespace App\Tests\Helper\Bus;

use App\Shared\Application\Bus\QueryBusInterface;
use App\Shared\Application\Bus\QueryInterface;

/** Double du bus de requetes quand la reponse depend de la requete (qui la pose, a quel numero) : une fonction repond, les requetes sont gardees. */
final class QueryBusParFonction implements QueryBusInterface
{
    /** @var list<QueryInterface> */
    private array $requetes = [];

    /** @param \Closure(QueryInterface): mixed $reponse */
    public function __construct(private readonly \Closure $reponse)
    {
    }

    public function ask(QueryInterface $requete): mixed
    {
        $this->requetes[] = $requete;

        return ($this->reponse)($requete);
    }

    /** @return list<QueryInterface> */
    public function requetes(): array
    {
        return $this->requetes;
    }
}
