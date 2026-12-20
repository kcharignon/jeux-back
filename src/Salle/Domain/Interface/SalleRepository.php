<?php

declare(strict_types=1);

namespace App\Salle\Domain\Interface;

use App\Salle\Domain\Model\CodeSalle;
use App\Salle\Domain\Model\JoueurId;
use App\Salle\Domain\Model\Salle;

/**
 * Charger pour modifier. Les deux lectures VERROUILLENT la salle jusqu'a la fin de la commande (transaction du bus) :
 * deux arrivees simultanees pour la derniere place se suivent, la seconde voit la salle pleine.
 */
interface SalleRepository
{
    /** La salle de ce code si elle n'a pas expire (une salle expiree n'existe plus pour personne). */
    public function trouverParCode(CodeSalle $code, \DateTimeImmutable $maintenant): ?Salle;

    /** La salle ou se trouve le joueur, MEME expiree (non purgee) : il doit pouvoir la quitter pour en rejoindre une autre. */
    public function trouverCourante(JoueurId $joueur): ?Salle;

    /** La salle qui joue cette partie, MEME expiree : la partie finie doit la liberer. Verrouillee comme les autres lectures. */
    public function trouverParPartie(string $partieId): ?Salle;

    /** Faux si une ligne a ce code existe, expiree ou non (le code est unique tant que la ligne n'est pas purgee). */
    public function codeDisponible(CodeSalle $code): bool;

    /** Cree la salle ou remplace ses membres. */
    public function enregistrer(Salle $salle): void;

    public function supprimer(Salle $salle): void;
}
