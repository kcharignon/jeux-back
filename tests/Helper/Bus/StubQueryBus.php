<?php

declare(strict_types=1);

namespace App\Tests\Helper\Bus;

use App\Shared\Application\Bus\QueryBusInterface;
use App\Shared\Application\Bus\QueryInterface;

/**
 * Double du bus de requetes pour tester un controller : rend la reponse programmee pour la classe de la requete
 * (`repondre(LireMoiQuery::class, $dto)`), garde les requetes posees. Une requete non programmee echoue : un test
 * ne doit pas passer par hasard.
 */
final class StubQueryBus implements QueryBusInterface
{
    /** @var array<class-string<QueryInterface>, mixed> */
    private array $reponses = [];
    /** @var array<class-string<QueryInterface>, \Throwable> */
    private array $echecs = [];
    /** @var list<QueryInterface> */
    private array $requetes = [];

    /** @param class-string<QueryInterface> $classeRequete */
    public function repondre(string $classeRequete, mixed $reponse): void
    {
        $this->reponses[$classeRequete] = $reponse;
    }

    /** @param class-string<QueryInterface> $classeRequete */
    public function echouer(string $classeRequete, \Throwable $echec): void
    {
        $this->echecs[$classeRequete] = $echec;
    }

    public function ask(QueryInterface $requete): mixed
    {
        $this->requetes[] = $requete;
        if (isset($this->echecs[$requete::class])) {
            throw $this->echecs[$requete::class];
        }
        if (!array_key_exists($requete::class, $this->reponses)) {
            throw new \LogicException(sprintf('StubQueryBus : aucune reponse programmee pour %s.', $requete::class));
        }

        return $this->reponses[$requete::class];
    }

    /** @return list<QueryInterface> */
    public function requetes(): array
    {
        return $this->requetes;
    }
}
