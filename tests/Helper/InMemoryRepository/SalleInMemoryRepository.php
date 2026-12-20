<?php

declare(strict_types=1);

namespace App\Tests\Helper\InMemoryRepository;

use App\Salle\Domain\Event\EvenementSalle;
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
    /** @var array<string, list<EvenementSalle>> par code, dans l'ordre d'ecriture (le journal, sans `seq`) */
    private array $journal = [];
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

    public function trouverParPartie(string $partieId): ?Salle
    {
        foreach ($this->salles as $salle) {
            if ($salle->partie()?->id === $partieId) {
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
        // Comme le vrai repository : les evenements sortent de l'agregat et vont au journal, la copie gardee n'en porte plus.
        foreach ($salle->tirerEvenements() as $evenement) {
            $this->journal[$salle->code()->valeur()][] = $evenement;
        }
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

    /** @return list<EvenementSalle> le journal de la salle, dans l'ordre */
    public function evenements(string $code): array
    {
        return $this->journal[$code] ?? [];
    }

    /** @return list<string> les codes des salles gardees */
    public function codes(): array
    {
        return array_keys($this->salles);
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
