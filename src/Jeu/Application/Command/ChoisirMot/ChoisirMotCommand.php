<?php

declare(strict_types=1);

namespace App\Jeu\Application\Command\ChoisirMot;

use App\Shared\Application\Bus\CommandInterface;

/** Un dessinateur a CHOISI ce mot parmi trois : son poids monte de 1. Jamais pour un mot pris d'office (delai ecoule). */
final readonly class ChoisirMotCommand implements CommandInterface
{
    public function __construct(public string $mot)
    {
    }
}
