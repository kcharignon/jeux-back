<?php

declare(strict_types=1);

namespace App\Identite\Domain\Service;

/**
 * Duree de vie d'un joueur (ADR 0007 point 4) : 8 h, repoussees de 8 h par une requete authentifiee quand il lui reste
 * moins de 4 h (au plus une ecriture toutes les 4 h par joueur actif). Valeurs de depart, a ajuster par mesure.
 */
final class DureeDeVieJoueur
{
    public const DUREE = 'PT8H';
    public const SEUIL_DE_PROLONGATION = 'PT4H';

    public static function expirationDepuis(\DateTimeImmutable $instant): \DateTimeImmutable
    {
        return $instant->add(new \DateInterval(self::DUREE));
    }

    /** Vrai s'il reste strictement moins de 4 h avant l'expiration. */
    public static function doitEtreProlonge(\DateTimeImmutable $expireLe, \DateTimeImmutable $maintenant): bool
    {
        return $expireLe < $maintenant->add(new \DateInterval(self::SEUIL_DE_PROLONGATION));
    }
}
