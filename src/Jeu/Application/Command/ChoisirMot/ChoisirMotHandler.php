<?php

declare(strict_types=1);

namespace App\Jeu\Application\Command\ChoisirMot;

use App\Jeu\Domain\Jeux\DessineDesMots\ChoixDeMots;
use App\Jeu\Domain\Jeux\DessineDesMots\Dictionnaire;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class ChoisirMotHandler
{
    public function __construct(private Dictionnaire $dictionnaire, private ChoixDeMots $choix)
    {
    }

    public function __invoke(ChoisirMotCommand $commande): void
    {
        // Un mot hors dictionnaire ne vient pas du tirage : erreur de programmation, pas un cas de joueur.
        if (!$this->dictionnaire->connait($commande->mot)) {
            throw new \InvalidArgumentException('Ce mot n\'est pas au dictionnaire.');
        }

        $this->choix->incrementer($commande->mot);
    }
}
