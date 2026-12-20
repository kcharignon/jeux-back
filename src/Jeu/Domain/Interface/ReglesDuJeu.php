<?php

declare(strict_types=1);

namespace App\Jeu\Domain\Interface;

use App\Jeu\Domain\Exception\PartieException;
use App\Jeu\Domain\Model\Action;
use App\Jeu\Domain\Model\Transition;
use App\Shared\Domain\Interface\RandomSource;

/**
 * Les regles d'un jeu (ADR 0004) : PURES et DETERMINISTES. Aucune horloge, aucun identifiant, aucun alea autre que celui
 * qu'on leur passe, aucune base, aucun framework : memes etat, action, alea et instant, meme resultat.
 *
 * L'etat est un tableau JSON-compatible (il est garde tel quel en base) ; les dates qu'il porte sont des entiers
 * (millisecondes Unix), jamais des objets. Les delais sont des ECHEANCES dans l'etat : le serveur dit « le temps est
 * ecoule » par l'action systeme `temps_ecoule`, jamais le client. Les joueurs sont leurs identifiants publics de membre.
 */
interface ReglesDuJeu
{
    /** Identifiant stable du jeu (`dessine-des-mots`), celui du catalogue et de l'API. */
    public function identifiant(): string;

    /** Nom affiche aux joueurs. */
    public function nom(): string;

    public function joueursMin(): int;

    public function joueursMax(): int;

    /**
     * @param list<string> $joueurs dans l'ordre d'arrivee dans la salle, entre `joueursMin()` et `joueursMax()`
     */
    public function etatInitial(array $joueurs, RandomSource $alea, \DateTimeImmutable $maintenant): Transition;

    /**
     * @param array<string, mixed> $etat
     *
     * @throws PartieException `ACTION_ILLEGALE` : l'etat est alors inchange (rien n'est ecrit)
     */
    public function appliquer(array $etat, Action $action, RandomSource $alea, \DateTimeImmutable $maintenant): Transition;

    /**
     * Tout ce qui part vers un client passe par ici : la vue de `$joueur` (un membre de la partie, ou un spectateur
     * inconnu de la liste des joueurs). L'etat complet ne sort jamais du serveur.
     *
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed> JSON-compatible
     */
    public function vuePour(array $etat, string $joueur): array;

    /** @param array<string, mixed> $etat */
    public function estTerminee(array $etat): bool;

    /**
     * Du premier au dernier ; a egalite de points, l'ordre d'arrivee departage.
     *
     * @param array<string, mixed> $etat
     *
     * @return list<array{joueur: string, points: int}>
     */
    public function classement(array $etat): array;

    /**
     * Le prochain instant ou le serveur doit emettre `temps_ecoule` (null : personne n'attend le temps).
     *
     * @param array<string, mixed> $etat
     */
    public function echeance(array $etat): ?\DateTimeImmutable;
}
