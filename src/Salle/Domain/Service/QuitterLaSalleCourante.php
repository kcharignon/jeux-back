<?php

declare(strict_types=1);

namespace App\Salle\Domain\Service;

use App\Salle\Domain\Interface\SalleRepository;
use App\Salle\Domain\Model\JoueurId;

/**
 * Un joueur n'est que dans une salle : avant d'en creer ou d'en rejoindre une, il quitte l'ancienne, dans la meme
 * transaction (si la nouvelle refuse, la commande s'arrete AVANT d'appeler ce service et rien ne bouge). L'ancienne est
 * enregistree avant la nouvelle : la base n'accepte pas un joueur dans deux salles, meme un instant.
 */
final readonly class QuitterLaSalleCourante
{
    public function __construct(private SalleRepository $salles)
    {
    }

    public function quitter(JoueurId $joueur): void
    {
        $ancienne = $this->salles->trouverCourante($joueur);
        if (null === $ancienne) {
            return;
        }
        $ancienne->quitter($joueur);
        if ($ancienne->estVide()) {
            $this->salles->supprimer($ancienne);

            return;
        }
        $this->salles->enregistrer($ancienne);
    }
}
