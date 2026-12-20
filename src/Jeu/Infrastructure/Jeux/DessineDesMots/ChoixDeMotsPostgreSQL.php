<?php

declare(strict_types=1);

namespace App\Jeu\Infrastructure\Jeux\DessineDesMots;

use App\Jeu\Domain\Jeux\DessineDesMots\ChoixDeMots;
use Doctrine\DBAL\Connection;

/** Dans la transaction du bus de commandes : un choix compte une fois, ou pas du tout. */
final readonly class ChoixDeMotsPostgreSQL implements ChoixDeMots
{
    public function __construct(private Connection $connexion)
    {
    }

    public function incrementer(string $mot): void
    {
        $this->connexion->executeStatement(
            'INSERT INTO mot_choix (mot, nombre) VALUES (:mot, 1) ON CONFLICT (mot) DO UPDATE SET nombre = mot_choix.nombre + 1',
            ['mot' => $mot],
        );
    }

    public function solder(): int
    {
        return (int) $this->connexion->executeStatement('DELETE FROM mot_choix');
    }
}
