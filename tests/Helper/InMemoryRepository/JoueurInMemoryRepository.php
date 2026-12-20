<?php

declare(strict_types=1);

namespace App\Tests\Helper\InMemoryRepository;

use App\Identite\Domain\Interface\JoueurRepository;
use App\Identite\Domain\Model\Joueur;
use App\Identite\Domain\Model\JoueurId;

/**
 * Double fonctionnel : il stocke et retrouve (et ne retrouve pas un joueur expire). Il garde une COPIE a l'enregistrement
 * et a la lecture, comme la vraie base : modifier un objet charge ne change rien tant qu'on n'enregistre pas.
 */
final class JoueurInMemoryRepository implements JoueurRepository
{
    /** @var array<string, Joueur> */
    private array $joueurs = [];
    private int $enregistrements = 0;

    public function trouverActif(JoueurId $id, \DateTimeImmutable $maintenant): ?Joueur
    {
        $joueur = $this->joueurs[$id->valeur()] ?? null;
        if (null === $joueur || $joueur->estExpire($maintenant)) {
            return null;
        }

        return self::copier($joueur);
    }

    public function enregistrer(Joueur $joueur): void
    {
        $this->joueurs[$joueur->id()->valeur()] = self::copier($joueur);
        ++$this->enregistrements;
    }

    /** Le joueur tel qu'il est stocke, sans filtre d'expiration (pour les assertions d'un test). */
    public function lire(string $id): ?Joueur
    {
        return $this->joueurs[$id] ?? null;
    }

    public function nombreDEnregistrements(): int
    {
        return $this->enregistrements;
    }

    private static function copier(Joueur $joueur): Joueur
    {
        return Joueur::charger([
            'id' => $joueur->id()->valeur(),
            'pseudo' => $joueur->pseudo()->valeur(),
            'creeLe' => $joueur->creeLe(),
            'expireLe' => $joueur->expireLe(),
        ]);
    }
}
