<?php

declare(strict_types=1);

namespace App\Tests\Helper\Builder;

use App\Salle\Domain\Model\Salle;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;

/**
 * Fabrique une salle pour un test : valeurs par defaut valides, un test ne precise que ce qui compte pour lui.
 * Par defaut : code K7M2QX, creee a midi (expire a 20 h), l'hote est le joueur 1 (« Lea »).
 */
final class SalleBuilder
{
    private string $id;
    private string $code = 'K7M2QX';
    private \DateTimeImmutable $creeLe;
    private int $capacite = 8;
    /** @var array{jeu: string, id: string}|null */
    private ?array $partie = null;
    /** @var list<array{id: string, joueurId: string, pseudo: string, rejointLe: \DateTimeImmutable, estHote: bool}> */
    private array $membres = [];

    private function __construct()
    {
        $this->id = ControlledUuidGenerator::identifiant(100);
        $this->creeLe = new \DateTimeImmutable('2026-12-20T12:00:00+00:00');
    }

    public static function uneSalle(): self
    {
        return new self();
    }

    public function avecId(int $numero): self
    {
        $this->id = ControlledUuidGenerator::identifiant($numero);

        return $this;
    }

    public function avecCode(string $code): self
    {
        $this->code = $code;

        return $this;
    }

    public function creeLe(string $instant): self
    {
        $this->creeLe = new \DateTimeImmutable($instant);

        return $this;
    }

    /** La salle joue deja une partie. */
    public function avecPartie(string $jeu, int $numero): self
    {
        $this->partie = ['jeu' => $jeu, 'id' => ControlledUuidGenerator::identifiant($numero)];

        return $this;
    }

    public function avecCapacite(int $capacite): self
    {
        $this->capacite = $capacite;

        return $this;
    }

    /** Le premier membre ajoute est l'hote ; les suivants arrivent une minute apres le precedent. */
    public function avecMembre(int $numeroJoueur, string $pseudo): self
    {
        $this->membres[] = [
            'id' => self::idMembre($numeroJoueur),
            'joueurId' => ControlledUuidGenerator::identifiant($numeroJoueur),
            'pseudo' => $pseudo,
            'rejointLe' => $this->creeLe->modify('+'.count($this->membres).' minutes'),
            'estHote' => [] === $this->membres,
        ];

        return $this;
    }

    /** Remplit la salle de joueurs « Joueur2 » a « JoueurN » (numeros 2 a N), apres l'hote. */
    public function pleine(): self
    {
        for ($numero = count($this->membres) + 1; count($this->membres) < $this->capacite; ++$numero) {
            $this->avecMembre($numero, 'Joueur'.$numero);
        }

        return $this;
    }

    /** L'identifiant public du membre du joueur `$numeroJoueur` : `MEMBREAB` pour 1, `MEMBREAC` pour 2... (jamais de 0, 1, I, L, O). */
    public static function idMembre(int $numeroJoueur): string
    {
        $lettres = 'ABCDEFGHJK';

        return 'MEMBRE'.$lettres[intdiv($numeroJoueur, 10) % 10].$lettres[$numeroJoueur % 10];
    }

    public function build(): Salle
    {
        $membres = [] === $this->membres
            ? [['id' => self::idMembre(1), 'joueurId' => ControlledUuidGenerator::identifiant(1), 'pseudo' => 'Lea', 'rejointLe' => $this->creeLe, 'estHote' => true]]
            : $this->membres;

        return Salle::charger([
            'id' => $this->id,
            'code' => $this->code,
            'creeLe' => $this->creeLe,
            'expireLe' => $this->creeLe->modify('+8 hours'),
            'capacite' => $this->capacite,
            'membres' => $membres,
            'partie' => $this->partie,
        ]);
    }
}
