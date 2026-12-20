<?php

declare(strict_types=1);

namespace App\Shared\Domain\Interface;

/**
 * Source d'identifiants. Un identifiant de joueur est un uuid v7 tire par le serveur (ADR 0007) ;
 * le domaine le recoit, il ne le fabrique pas.
 */
interface UuidGenerator
{
    /** Un uuid v7 en minuscules, forme canonique (36 caracteres). */
    public function generer(): string;
}
