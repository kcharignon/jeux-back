<?php

declare(strict_types=1);

namespace App\Identite\Domain\Model;

/**
 * Le droit d'ouvrir UNE connexion WebSocket (ADR 0007 point 6) : un secret de 32 octets rendu une seule fois au joueur,
 * valable 30 secondes, a usage unique. Seule son empreinte SHA-256 est gardee : une fuite de la base ne donne aucun
 * ticket utilisable. Le secret ne passe jamais par le domaine, seulement son empreinte.
 */
final readonly class TicketRealtime
{
    public const DUREE_EN_SECONDES = 30;
    private const FORMAT_SECRET = '/^[A-Za-z0-9_-]{43}$/D';

    private function __construct(
        private string $empreinte,
        private JoueurId $joueurId,
        private \DateTimeImmutable $expireLe,
    ) {
    }

    public static function emettre(string $secret, JoueurId $joueur, \DateTimeImmutable $maintenant): self
    {
        return new self(self::empreinteDe($secret), $joueur, $maintenant->modify('+'.self::DUREE_EN_SECONDES.' seconds'));
    }

    /** Empreinte du secret : 64 caracteres hexadecimaux. */
    public static function empreinteDe(string $secret): string
    {
        return hash('sha256', $secret);
    }

    /** Un secret mal forme ne peut pas etre un ticket : on le refuse sans interroger la base. */
    public static function aLaForme(string $secret): bool
    {
        return 1 === preg_match(self::FORMAT_SECRET, $secret);
    }

    public function empreinte(): string
    {
        return $this->empreinte;
    }

    public function joueurId(): JoueurId
    {
        return $this->joueurId;
    }

    public function expireLe(): \DateTimeImmutable
    {
        return $this->expireLe;
    }
}
