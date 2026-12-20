<?php

declare(strict_types=1);

namespace App\Salle\Domain\Model;

use App\Salle\Domain\Event\EvenementSalle;
use App\Salle\Domain\Event\MembreArrive;
use App\Salle\Domain\Event\MembreParti;
use App\Salle\Domain\Event\MembreRenomme;
use App\Salle\Domain\Event\PartieLancee;
use App\Salle\Domain\Event\PartieTerminee;
use App\Salle\Domain\Exception\SalleException;

/**
 * Une salle temporaire (ADR 0007 points 3 et 4) : un code, au plus 8 joueurs, 8 h de vie, un hote. Les membres sont
 * gardes dans l'ordre d'arrivee ; quand l'hote part, le plus ancien des autres le devient ; la salle vide n'existe plus.
 * Un joueur n'est que dans UNE salle : c'est une regle de la base (`membre_salle.joueur_id` est la cle), et le service
 * `QuitterLaSalleCourante` la respecte avant d'entrer dans une autre.
 *
 * Chaque changement visible des autres membres (arrivee, depart, renommage) leve un evenement (ADR 0011) que le repository
 * tire et ecrit au journal dans la meme transaction : `tirerEvenements()`.
 */
final class Salle
{
    public const CAPACITE = 8;
    private const DUREE_DE_VIE = '+8 hours';

    /** @param list<Membre> $membres dans l'ordre d'arrivee */
    private function __construct(
        private readonly SalleId $id,
        private readonly CodeSalle $code,
        private readonly \DateTimeImmutable $creeLe,
        private readonly \DateTimeImmutable $expireLe,
        private readonly int $capacite,
        private array $membres,
        private ?PartieEnCours $partie = null,
        /** @var list<EvenementSalle> en attente d'ecriture au journal */
        private array $evenements = [],
    ) {
    }

    /** Le createur est l'hote ; la salle expire 8 h apres sa creation, quoi qu'il arrive ensuite. */
    public static function creer(SalleId $id, CodeSalle $code, JoueurId $hote, MembreId $idHote, Pseudo $pseudo, \DateTimeImmutable $maintenant): self
    {
        return new self(
            $id,
            $code,
            $maintenant,
            $maintenant->modify(self::DUREE_DE_VIE),
            self::CAPACITE,
            [new Membre($idHote, $hote, $pseudo, $maintenant, true)],
            null,
            [new MembreArrive($idHote, $pseudo, true)],
        );
    }

    /**
     * Reserve a l'infrastructure et aux builders de test.
     *
     * @param array{id: string, code: string, creeLe: \DateTimeImmutable, expireLe: \DateTimeImmutable, capacite: int, membres: list<array{id: string, joueurId: string, pseudo: string, rejointLe: \DateTimeImmutable, estHote: bool}>, partie?: array{jeu: string, id: string}|null} $donnees
     */
    public static function charger(array $donnees): self
    {
        return new self(
            SalleId::depuis($donnees['id']),
            CodeSalle::depuis($donnees['code']),
            $donnees['creeLe'],
            $donnees['expireLe'],
            $donnees['capacite'],
            array_map(
                static fn (array $membre): Membre => new Membre(MembreId::depuis($membre['id']), JoueurId::depuis($membre['joueurId']), Pseudo::depuis($membre['pseudo']), $membre['rejointLe'], $membre['estHote']),
                $donnees['membres'],
            ),
            isset($donnees['partie']) ? new PartieEnCours($donnees['partie']['jeu'], $donnees['partie']['id']) : null,
        );
    }

    /**
     * Idempotent : un joueur deja membre (rafraichissement, retour apres coupure) ne change rien, et garde son pseudo (pour le changer : `renommer`).
     *
     * @throws SalleException `SALLE_PLEINE`, ou `PSEUDO_DEJA_PRIS` (la salle est alors inchangee)
     */
    public function rejoindre(JoueurId $joueur, Pseudo $pseudo, MembreId $id, \DateTimeImmutable $maintenant): void
    {
        if ($this->aMembre($joueur)) {
            return;
        }
        if (count($this->membres) >= $this->capacite) {
            throw SalleException::pleine();
        }
        foreach ($this->membres as $membre) {
            if ($membre->pseudo()->cle() === $pseudo->cle()) {
                throw SalleException::pseudoDejaPris();
            }
        }
        $this->membres[] = new Membre($id, $joueur, $pseudo, $maintenant, false);
        $this->evenements[] = new MembreArrive($id, $pseudo, false);
    }

    /**
     * Un membre change de pseudo quand il veut (ADR 0007 point 3, amende le 2026-12-20) ; qui n'est pas membre ne change rien.
     * Il garde sa place et son rang. Une ecriture proche du sien (casse, accents) est permise : seuls les AUTRES comptent.
     *
     * @throws SalleException `PSEUDO_DEJA_PRIS` (la salle est alors inchangee)
     */
    public function renommer(JoueurId $joueur, Pseudo $pseudo): void
    {
        $renomme = $this->membre($joueur);
        if (null === $renomme) {
            return;
        }
        foreach ($this->membres as $membre) {
            if (!$membre->joueurId()->estLe($joueur) && $membre->pseudo()->cle() === $pseudo->cle()) {
                throw SalleException::pseudoDejaPris();
            }
        }
        // Meme pseudo, lettre pour lettre : rien ne change, donc aucun evenement.
        if ($renomme->pseudo()->valeur() === $pseudo->valeur()) {
            return;
        }
        $this->evenements[] = new MembreRenomme($renomme->id(), $pseudo);
        $this->membres = array_map(
            static fn (Membre $membre): Membre => $membre->joueurId()->estLe($joueur) ? $membre->avecPseudo($pseudo) : $membre,
            $this->membres,
        );
    }

    /** Sans reproche : qui n'est pas membre ne change rien. Si l'hote part, le membre arrive le plus tot le devient. */
    public function quitter(JoueurId $joueur): void
    {
        $partant = $this->membre($joueur);
        if (null === $partant) {
            return;
        }
        $this->membres = array_values(array_filter($this->membres, static fn (Membre $membre): bool => !$membre->joueurId()->estLe($joueur)));
        $nouvelHote = null;
        if ($partant->estHote() && [] !== $this->membres) {
            $this->membres[0] = $this->membres[0]->devenirHote();
            $nouvelHote = $this->membres[0]->id();
        }
        $this->evenements[] = new MembreParti($partant->id(), $nouvelHote);
    }

    /**
     * L'hote lance une partie : les membres d'aujourd'hui en sont les joueurs (qui arrivera apres regardera). Le nombre de joueurs
     * que le jeu accepte est verifie par le jeu lui-meme, avant que la salle ne change.
     *
     * @return list<string> les identifiants publics des membres, dans l'ordre d'arrivee : les joueurs de la partie
     *
     * @throws SalleException `PAS_DANS_LA_SALLE`, `PAS_HOTE`, ou `PARTIE_EN_COURS` (la salle est alors inchangee)
     */
    public function lancerPartie(JoueurId $joueur, string $jeu, string $partieId): array
    {
        $lanceur = $this->membre($joueur) ?? throw SalleException::pasDansLaSalle();
        if (!$lanceur->estHote()) {
            throw SalleException::pasHote();
        }
        if (null !== $this->partie) {
            throw SalleException::partieEnCours();
        }

        $this->partie = new PartieEnCours($jeu, $partieId);
        $this->evenements[] = new PartieLancee($this->partie);

        return array_map(static fn (Membre $membre): string => $membre->id()->valeur(), $this->membres);
    }

    /**
     * Le jeu dit que cette partie est finie : la salle en est libre. Sans reproche : une autre partie, ou aucune, ne change rien.
     *
     * @return bool vrai si la salle portait cette partie
     */
    public function terminerPartie(string $partieId): bool
    {
        if (null === $this->partie || $this->partie->id !== $partieId) {
            return false;
        }

        $this->partie = null;
        $this->evenements[] = new PartieTerminee($partieId);

        return true;
    }

    /**
     * Les evenements leves depuis le chargement, dans l'ordre ; la liste est videe (un evenement n'est ecrit qu'une fois).
     *
     * @return list<EvenementSalle>
     */
    public function tirerEvenements(): array
    {
        $evenements = $this->evenements;
        $this->evenements = [];

        return $evenements;
    }

    /** L'identifiant PUBLIC du membre qui est ce joueur (celui que voient les autres), ou null s'il n'est pas dans la salle. */
    public function idDuMembre(JoueurId $joueur): ?MembreId
    {
        return $this->membre($joueur)?->id();
    }

    public function aMembre(JoueurId $joueur): bool
    {
        return null !== $this->membre($joueur);
    }

    public function estVide(): bool
    {
        return [] === $this->membres;
    }

    public function estExpiree(\DateTimeImmutable $maintenant): bool
    {
        return $this->expireLe <= $maintenant;
    }

    public function id(): SalleId
    {
        return $this->id;
    }

    public function code(): CodeSalle
    {
        return $this->code;
    }

    public function creeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function expireLe(): \DateTimeImmutable
    {
        return $this->expireLe;
    }

    public function capacite(): int
    {
        return $this->capacite;
    }

    public function partie(): ?PartieEnCours
    {
        return $this->partie;
    }

    /** @return list<Membre> dans l'ordre d'arrivee */
    public function membres(): array
    {
        return $this->membres;
    }

    private function membre(JoueurId $joueur): ?Membre
    {
        foreach ($this->membres as $membre) {
            if ($membre->joueurId()->estLe($joueur)) {
                return $membre;
            }
        }

        return null;
    }
}
