<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

/**
 * Base des exceptions metier (une par agregat : `JoueurException`, `SalleException`).
 *
 * Elle porte un CODE STABLE en majuscules et en francais (`SALLE_PLEINE`), le meme que celui de l'API
 * (ADR 0006 point 4). Le message est ce code : jamais une donnee de joueur (pseudo, adresse), qui irait dans les journaux.
 * Les sous-classes sont `final`, leur constructeur est prive et elles exposent des methodes statiques nommees par cas
 * (`pleine()`, `pseudoDejaPris()`).
 */
abstract class ExceptionMetier extends \DomainException
{
    protected function __construct(private readonly string $codeErreur)
    {
        parent::__construct($codeErreur);
    }

    final public function codeErreur(): string
    {
        return $this->codeErreur;
    }
}
