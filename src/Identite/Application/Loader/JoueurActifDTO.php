<?php

declare(strict_types=1);

namespace App\Identite\Application\Loader;

/** Lecture interne d'un joueur non expire (le Loader la rend, les handlers de requete en tirent leur DTO public). */
final readonly class JoueurActifDTO
{
    public function __construct(public string $id, public string $pseudo, public \DateTimeImmutable $expireLe)
    {
    }
}
