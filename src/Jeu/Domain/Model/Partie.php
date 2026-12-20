<?php

declare(strict_types=1);

namespace App\Jeu\Domain\Model;

use App\Jeu\Domain\Exception\PartieException;
use App\Jeu\Domain\Interface\ReglesDuJeu;
use App\Jeu\Domain\Service\AleaDeGraine;

/**
 * Une partie (ADR 0004) : les joueurs (identifiants publics de membre), la graine (secrete, jamais envoyee), l'etat
 * courant et le journal des actions acceptees, numerotees de 1 a `seq` sans trou. L'etat est recalculable depuis la graine
 * et le journal : une partie se rejoue a l'identique. Les evenements de la creation portent le numero 0.
 *
 * Une action est rejouable : meme `id`, aucun effet de plus. Une action refusee par les regles ne change rien et n'entre
 * pas au journal. Les actions et evenements nouveaux attendent que le repository les ecrive : `tirerActions()`, `tirerEvenements()`.
 */
final class Partie
{
    /**
     * @param list<string>                   $joueurs
     * @param array<string, mixed>           $etat
     * @param list<string>                   $idsAppliques cles d'idempotence deja au journal
     * @param list<array{seq: int, action: Action}> $actions   actions nouvelles, pas encore ecrites
     * @param list<array{seq: int, evenement: EvenementDeJeu}> $evenements evenements nouveaux, pas encore ecrits
     */
    private function __construct(
        private readonly PartieId $id,
        private readonly string $jeu,
        private readonly int $graine,
        private readonly array $joueurs,
        private readonly \DateTimeImmutable $creeLe,
        private array $etat,
        private int $seq,
        private bool $terminee,
        private ?\DateTimeImmutable $echeance,
        private array $idsAppliques = [],
        private array $actions = [],
        private array $evenements = [],
    ) {
    }

    /**
     * @param list<string> $joueurs dans l'ordre d'arrivee
     *
     * @throws PartieException `NOMBRE_DE_JOUEURS_INVALIDE`
     */
    public static function creer(PartieId $id, ReglesDuJeu $regles, array $joueurs, int $graine, \DateTimeImmutable $maintenant): self
    {
        $nombre = count($joueurs);
        if ($nombre < $regles->joueursMin() || $nombre > $regles->joueursMax() || count(array_unique($joueurs)) !== $nombre) {
            throw PartieException::nombreDeJoueursInvalide();
        }

        $transition = $regles->etatInitial($joueurs, new AleaDeGraine($graine, 0), $maintenant);
        $partie = new self(
            $id,
            $regles->identifiant(),
            $graine,
            $joueurs,
            $maintenant,
            $transition->etat,
            0,
            $regles->estTerminee($transition->etat),
            $regles->echeance($transition->etat),
        );
        $partie->noter(0, $transition);

        return $partie;
    }

    /**
     * Reserve a l'infrastructure et aux builders de test.
     *
     * @param array{id: string, jeu: string, graine: int, joueurs: list<string>, creeLe: \DateTimeImmutable, etat: array<string, mixed>, seq: int, terminee: bool, echeance: ?\DateTimeImmutable, idsAppliques: list<string>} $donnees
     */
    public static function charger(array $donnees): self
    {
        return new self(
            PartieId::depuis($donnees['id']),
            $donnees['jeu'],
            $donnees['graine'],
            $donnees['joueurs'],
            $donnees['creeLe'],
            $donnees['etat'],
            $donnees['seq'],
            $donnees['terminee'],
            $donnees['echeance'],
            $donnees['idsAppliques'],
        );
    }

    /**
     * Idempotent : une action deja au journal (meme `id`) ne change rien. Une action systeme n'est acceptee que si elle
     * vient du serveur : l'appelant (le serveur temps reel) la construit, un joueur ne le peut pas (son `joueur` est renseigne).
     *
     * @throws PartieException `PARTIE_TERMINEE`, ou `ACTION_ILLEGALE` (la partie est alors inchangee)
     */
    public function appliquer(ReglesDuJeu $regles, Action $action, \DateTimeImmutable $maintenant): void
    {
        if (in_array($action->id, $this->idsAppliques, true)) {
            return;
        }
        if ($this->terminee) {
            throw PartieException::terminee();
        }
        if (null !== $action->joueur && !in_array($action->joueur, $this->joueurs, true)) {
            throw PartieException::actionIllegale();
        }

        $suivante = $this->seq + 1;
        $transition = $regles->appliquer($this->etat, $action, new AleaDeGraine($this->graine, $suivante), $maintenant);

        $this->etat = $transition->etat;
        $this->seq = $suivante;
        $this->terminee = $regles->estTerminee($transition->etat);
        $this->echeance = $this->terminee ? null : $regles->echeance($transition->etat);
        $this->idsAppliques[] = $action->id;
        $this->actions[] = ['seq' => $suivante, 'action' => $action];
        $this->noter($suivante, $transition);
    }

    /**
     * La vue d'un membre de la partie ou d'un spectateur (identifiant public de membre de la salle).
     *
     * @return array<string, mixed>
     */
    public function vuePour(ReglesDuJeu $regles, string $joueur): array
    {
        return $regles->vuePour($this->etat, $joueur);
    }

    /** @return list<array{joueur: string, points: int}> */
    public function classement(ReglesDuJeu $regles): array
    {
        return $regles->classement($this->etat);
    }

    /**
     * Les actions acceptees depuis le chargement, dans l'ordre ; la liste est videe.
     *
     * @return list<array{seq: int, action: Action}>
     */
    public function tirerActions(): array
    {
        $actions = $this->actions;
        $this->actions = [];

        return $actions;
    }

    /**
     * Les evenements produits depuis le chargement, sans les vider : pour prevenir les ecouteurs avant l'ecriture.
     *
     * @return list<array{seq: int, evenement: EvenementDeJeu}>
     */
    public function evenementsEnAttente(): array
    {
        return $this->evenements;
    }

    /**
     * Les evenements produits depuis le chargement, dans l'ordre ; la liste est videe.
     *
     * @return list<array{seq: int, evenement: EvenementDeJeu}>
     */
    public function tirerEvenements(): array
    {
        $evenements = $this->evenements;
        $this->evenements = [];

        return $evenements;
    }

    public function id(): PartieId
    {
        return $this->id;
    }

    public function jeu(): string
    {
        return $this->jeu;
    }

    /** Secrete : pour l'ecriture en base, jamais pour un message. */
    public function graine(): int
    {
        return $this->graine;
    }

    /** @return list<string> */
    public function joueurs(): array
    {
        return $this->joueurs;
    }

    public function creeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    /**
     * Complet et secret : pour l'ecriture en base, jamais pour un message (passer par `vuePour`).
     *
     * @return array<string, mixed>
     */
    public function etat(): array
    {
        return $this->etat;
    }

    /** Le numero de la derniere action acceptee (0 : aucune). */
    public function seq(): int
    {
        return $this->seq;
    }

    public function estTerminee(): bool
    {
        return $this->terminee;
    }

    /** Quand le serveur doit emettre `temps_ecoule` ; null : personne n'attend le temps. */
    public function echeance(): ?\DateTimeImmutable
    {
        return $this->echeance;
    }

    private function noter(int $seq, Transition $transition): void
    {
        foreach ($transition->evenements as $evenement) {
            $this->evenements[] = ['seq' => $seq, 'evenement' => $evenement];
        }
    }
}
