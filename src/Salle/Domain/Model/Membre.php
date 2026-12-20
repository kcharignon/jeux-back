<?php

declare(strict_types=1);

namespace App\Salle\Domain\Model;

/** Un joueur dans une salle. Immuable : devenir hote donne un nouveau membre. */
final readonly class Membre
{
    public function __construct(
        private MembreId $id,
        private JoueurId $joueurId,
        private Pseudo $pseudo,
        private \DateTimeImmutable $rejointLe,
        private bool $estHote,
    ) {
    }

    public function id(): MembreId
    {
        return $this->id;
    }

    public function joueurId(): JoueurId
    {
        return $this->joueurId;
    }

    public function pseudo(): Pseudo
    {
        return $this->pseudo;
    }

    public function rejointLe(): \DateTimeImmutable
    {
        return $this->rejointLe;
    }

    public function estHote(): bool
    {
        return $this->estHote;
    }

    public function avecPseudo(Pseudo $pseudo): self
    {
        return new self($this->id, $this->joueurId, $pseudo, $this->rejointLe, $this->estHote);
    }

    public function devenirHote(): self
    {
        return new self($this->id, $this->joueurId, $this->pseudo, $this->rejointLe, true);
    }
}
