<?php

declare(strict_types=1);

namespace App\Tests\Helper\InMemoryRepository;

use App\Salle\Domain\Interface\SalleRepository;
use App\Salle\Domain\Model\CodeSalle;
use App\Salle\Domain\Model\JoueurId;
use App\Salle\Domain\Model\Salle;

/**
 * Double fonctionnel : stocke, retrouve, ne rend pas une salle expiree par code. Il garde une COPIE a l'enregistrement
 * et a la lecture, comme la vraie base : modifier un objet charge ne change rien tant qu'on n'enregistre pas.
 */
final class SalleInMemoryRepository implements SalleRepository
{
    /** @var array<string, Salle> par code */
    private array $salles = [];
    private int $enregistrements = 0;
    private bool $plusAucunCodeLibre = false;

    public function trouverParCode(CodeSalle $code, \DateTimeImmutable $maintenant): ?Salle
    {
        $salle = $this->salles[$code->valeur()] ?? null;

        return null === $salle || $salle->estExpiree($maintenant) ? null : clone $salle;
    }

    public function trouverCourante(JoueurId $joueur): ?Salle
    {
        foreach ($this->salles as $salle) {
            if ($salle->aMembre($joueur)) {
                return clone $salle;
            }
        }

        return null;
    }

    public function codeDisponible(CodeSalle $code): bool
    {
        return !$this->plusAucunCodeLibre && !isset($this->salles[$code->valeur()]);
    }

    public function enregistrer(Salle $salle): void
    {
        $this->salles[$salle->code()->valeur()] = clone $salle;
        ++$this->enregistrements;
    }

    public function supprimer(Salle $salle): void
    {
        unset($this->salles[$salle->code()->valeur()]);
    }

    /** Pour tester l'echec apres plusieurs tirages. */
    public function refuserTousLesCodes(): void
    {
        $this->plusAucunCodeLibre = true;
    }

    /** La salle telle qu'elle est stockee, sans filtre d'expiration (pour les assertions d'un test). */
    public function lire(string $code): ?Salle
    {
        return $this->salles[$code] ?? null;
    }

    public function nombreDeSalles(): int
    {
        return count($this->salles);
    }

    public function nombreDEnregistrements(): int
    {
        return $this->enregistrements;
    }

    /** @return list<string> les pseudos de la salle, dans l'ordre d'arrivee */
    public function pseudos(string $code): array
    {
        return array_map(
            static fn ($membre): string => $membre->pseudo()->valeur(),
            ($this->salles[$code] ?? null)?->membres() ?? [],
        );
    }

    public function hote(string $code): ?string
    {
        foreach (($this->salles[$code] ?? null)?->membres() ?? [] as $membre) {
            if ($membre->estHote()) {
                return $membre->pseudo()->valeur();
            }
        }

        return null;
    }
}
