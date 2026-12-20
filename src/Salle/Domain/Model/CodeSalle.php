<?php

declare(strict_types=1);

namespace App\Salle\Domain\Model;

use App\Salle\Domain\Exception\SalleException;
use App\Shared\Domain\Interface\RandomSource;

/**
 * Le code qu'on partage pour inviter : 6 caracteres parmi 31 (ni I, L, O, 0 ni 1, qu'on confond a l'oral et a l'ecran),
 * toujours en majuscules, insensible a la casse a la lecture. Tire par `RandomSource` (jamais `random_int`), donc rejouable.
 */
final readonly class CodeSalle
{
    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    public const LONGUEUR = 6;
    private const FORMAT = '/^[ABCDEFGHJKMNPQRSTUVWXYZ2-9]{6}$/D';

    private function __construct(private string $valeur)
    {
    }

    public static function tirer(RandomSource $alea): self
    {
        $code = '';
        for ($i = 0; $i < self::LONGUEUR; ++$i) {
            $code .= self::ALPHABET[$alea->entierEntre(0, strlen(self::ALPHABET) - 1)];
        }

        return new self($code);
    }

    /** Null quand le texte n'est pas un code : l'appelant decide (404 en lecture, rien a faire en quittant). */
    public static function essayer(string $brut): ?self
    {
        $majuscules = strtoupper($brut);

        return 1 === preg_match(self::FORMAT, $majuscules) ? new self($majuscules) : null;
    }

    /** @throws SalleException `SALLE_INTROUVABLE` quand le texte n'est pas un code (comme un code inconnu : aucune difference) */
    public static function depuis(string $brut): self
    {
        return self::essayer($brut) ?? throw SalleException::introuvable();
    }

    public function valeur(): string
    {
        return $this->valeur;
    }
}
