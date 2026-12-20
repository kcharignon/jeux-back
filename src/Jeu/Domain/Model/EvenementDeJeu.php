<?php

declare(strict_types=1);

namespace App\Jeu\Domain\Model;

/**
 * Ce qu'une action change, a diffuser. `destinataire` null : public (tous les joueurs de la partie et ses spectateurs) ;
 * sinon l'identifiant public du SEUL membre qui le recoit (sa main, ses tentatives). Un evenement public ne contient jamais
 * ce qu'un joueur n'a pas le droit de voir.
 */
final readonly class EvenementDeJeu
{
    /** @param array<string, mixed> $donnees JSON-compatible */
    public function __construct(
        public string $type,
        public array $donnees,
        public ?string $destinataire = null,
    ) {
    }

    public function estPublic(): bool
    {
        return null === $this->destinataire;
    }
}
