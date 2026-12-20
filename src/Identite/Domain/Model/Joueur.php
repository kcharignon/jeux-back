<?php

declare(strict_types=1);

namespace App\Identite\Domain\Model;

use App\Identite\Domain\Service\DureeDeVieJoueur;

/** Un joueur temporaire : un pseudo, un identifiant secret, une date d'expiration. Pas de compte. */
final class Joueur
{
    private function __construct(
        private readonly JoueurId $id,
        private Pseudo $pseudo,
        private readonly \DateTimeImmutable $creeLe,
        private \DateTimeImmutable $expireLe,
    ) {
    }

    public static function creer(JoueurId $id, Pseudo $pseudo, \DateTimeImmutable $maintenant): self
    {
        return new self($id, $pseudo, $maintenant, DureeDeVieJoueur::expirationDepuis($maintenant));
    }

    /**
     * Reserve a l'infrastructure (repository) et aux builders de test : reconstitue un joueur deja cree.
     *
     * @param array{id: string, pseudo: string, creeLe: \DateTimeImmutable, expireLe: \DateTimeImmutable} $donnees
     */
    public static function charger(array $donnees): self
    {
        return new self(JoueurId::depuis($donnees['id']), Pseudo::depuis($donnees['pseudo']), $donnees['creeLe'], $donnees['expireLe']);
    }

    /** Repousse l'expiration de 8 h s'il reste moins de 4 h. Rend vrai si quelque chose a change. */
    public function prolonger(\DateTimeImmutable $maintenant): bool
    {
        if (!DureeDeVieJoueur::doitEtreProlonge($this->expireLe, $maintenant)) {
            return false;
        }
        $this->expireLe = DureeDeVieJoueur::expirationDepuis($maintenant);

        return true;
    }

    /**
     * Repousse l'expiration au moins jusqu'a cet instant, jamais en arriere (invariant : un joueur membre d'une salle non
     * expiree n'expire pas avant elle). Rend vrai si quelque chose a change.
     */
    public function prolongerJusqua(\DateTimeImmutable $instant): bool
    {
        if ($instant <= $this->expireLe) {
            return false;
        }
        $this->expireLe = $instant;

        return true;
    }

    /** Le joueur change de pseudo quand il veut (ADR 0007 point 3, amende le 2026-12-20). Rend vrai si quelque chose a change. */
    public function renommer(Pseudo $pseudo): bool
    {
        if ($pseudo->valeur() === $this->pseudo->valeur()) {
            return false;
        }
        $this->pseudo = $pseudo;

        return true;
    }

    public function estExpire(\DateTimeImmutable $maintenant): bool
    {
        return $maintenant >= $this->expireLe;
    }

    public function id(): JoueurId
    {
        return $this->id;
    }

    public function pseudo(): Pseudo
    {
        return $this->pseudo;
    }

    public function creeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function expireLe(): \DateTimeImmutable
    {
        return $this->expireLe;
    }
}
