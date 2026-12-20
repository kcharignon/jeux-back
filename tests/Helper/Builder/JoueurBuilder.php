<?php

declare(strict_types=1);

namespace App\Tests\Helper\Builder;

use App\Identite\Domain\Model\Joueur;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;

/** Fabrique un joueur pour un test : des valeurs par defaut valides, un test ne precise que ce qui compte pour lui. */
final class JoueurBuilder
{
    private string $id;
    private string $pseudo = 'Lea';
    private \DateTimeImmutable $creeLe;
    private ?\DateTimeImmutable $expireLe = null;

    private function __construct()
    {
        $this->id = ControlledUuidGenerator::identifiant(1);
        $this->creeLe = new \DateTimeImmutable('2026-12-20T12:00:00+00:00');
    }

    public static function unJoueur(): self
    {
        return new self();
    }

    public function avecId(string $id): self
    {
        $this->id = $id;

        return $this;
    }

    public function avecPseudo(string $pseudo): self
    {
        $this->pseudo = $pseudo;

        return $this;
    }

    public function creeLe(string $instant): self
    {
        $this->creeLe = new \DateTimeImmutable($instant);

        return $this;
    }

    public function expireLe(string $instant): self
    {
        $this->expireLe = new \DateTimeImmutable($instant);

        return $this;
    }

    public function build(): Joueur
    {
        return Joueur::charger([
            'id' => $this->id,
            'pseudo' => $this->pseudo,
            'creeLe' => $this->creeLe,
            'expireLe' => $this->expireLe ?? $this->creeLe->modify('+8 hours'),
        ]);
    }
}
