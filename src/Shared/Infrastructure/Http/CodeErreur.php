<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

/**
 * Les codes d'erreur de l'API et leur statut HTTP (ADR 0006 point 4). Meme liste que le schema `CodeErreur`
 * du contrat (`docs/api/openapi.json`) : un test la compare. Un code se retire jamais ; on en ajoute.
 */
enum CodeErreur: string
{
    case RequeteInvalide = 'REQUETE_INVALIDE';
    case PseudoInvalide = 'PSEUDO_INVALIDE';
    case NonAuthentifie = 'NON_AUTHENTIFIE';
    case PasDansLaSalle = 'PAS_DANS_LA_SALLE';
    case SalleIntrouvable = 'SALLE_INTROUVABLE';
    case SallePleine = 'SALLE_PLEINE';
    case PseudoDejaPris = 'PSEUDO_DEJA_PRIS';
    case TropDeRequetes = 'TROP_DE_REQUETES';
    case ErreurInterne = 'ERREUR_INTERNE';

    public function statut(): int
    {
        return match ($this) {
            self::RequeteInvalide => 400,
            self::NonAuthentifie => 401,
            self::PasDansLaSalle => 403,
            self::SalleIntrouvable => 404,
            self::SallePleine, self::PseudoDejaPris => 409,
            self::PseudoInvalide => 422,
            self::TropDeRequetes => 429,
            self::ErreurInterne => 500,
        };
    }
}
