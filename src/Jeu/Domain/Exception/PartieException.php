<?php

declare(strict_types=1);

namespace App\Jeu\Domain\Exception;

use App\Shared\Domain\Exception\ExceptionMetier;

/** Une methode statique par cas : le code est celui du contrat (`CodeErreur`), le front le traduit. */
final class PartieException extends ExceptionMetier
{
    public static function introuvable(): self
    {
        return new self('PARTIE_INTROUVABLE');
    }

    public static function jeuInconnu(): self
    {
        return new self('JEU_INCONNU');
    }

    /** Moins de joueurs que le jeu n'en demande, ou plus qu'il n'en accepte. */
    public static function nombreDeJoueursInvalide(): self
    {
        return new self('NOMBRE_DE_JOUEURS_INVALIDE');
    }

    /** L'action est refusee par les regles (pas son tour, hors bornes, mauvaise phase) : rien ne change. */
    public static function actionIllegale(): self
    {
        return new self('ACTION_ILLEGALE');
    }

    /** Le dessinateur (ou qui n'est plus dans la partie) ne propose pas de mot. */
    public static function pasDevineur(): self
    {
        return new self('PAS_DEVINEUR');
    }

    public static function terminee(): self
    {
        return new self('PARTIE_TERMINEE');
    }
}
