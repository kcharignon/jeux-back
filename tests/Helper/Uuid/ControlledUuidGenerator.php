<?php

declare(strict_types=1);

namespace App\Tests\Helper\Uuid;

use App\Shared\Domain\Interface\UuidGenerator;

/** Rend, dans l'ordre, les identifiants fournis par le test ; echoue bruyamment s'il en manque. */
final class ControlledUuidGenerator implements UuidGenerator
{
    /** @var list<string> */
    private array $restants;

    public function __construct(string ...$identifiants)
    {
        $this->restants = array_values($identifiants);
    }

    /** Un uuid v7 valide et stable pour le numero donne : `identifiant(1)`, `identifiant(2)`... */
    public static function identifiant(int $numero): string
    {
        return sprintf('018f0000-0000-7000-8000-%012d', $numero);
    }

    public function generer(): string
    {
        $suivant = array_shift($this->restants);
        if (null === $suivant) {
            throw new \LogicException('ControlledUuidGenerator epuise : fournir plus d\'identifiants au test.');
        }

        return $suivant;
    }
}
