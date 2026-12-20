<?php

declare(strict_types=1);

namespace App\Jeu\Domain\Jeux\DessineDesMots;

use App\Shared\Domain\Interface\RandomSource;

/**
 * Le tirage des mots proposes au dessinateur : distincts, sans remise, au hasard PROPORTIONNELLEMENT a leur poids. Un mot de
 * poids 10 sort environ dix fois plus souvent qu'un mot de poids 1, donc les mots que l'on choisit souvent reviennent et les
 * mots rares ou desuets, laisses de cote, sortent peu. L'alea est celui qu'on passe : le tirage se rejoue.
 */
final class TirageDeMots
{
    /**
     * @param array<string, int> $poids mot => poids (au moins 1)
     *
     * @return list<string> `$nombre` mots distincts, dans l'ordre du tirage
     */
    public static function tirer(array $poids, int $nombre, RandomSource $alea): array
    {
        if ($nombre < 1 || $nombre > count($poids)) {
            throw new \InvalidArgumentException('Tirage de mots : le dictionnaire est plus petit que la demande.');
        }

        $reste = $poids;
        $total = array_sum($reste);
        $tires = [];
        for ($i = 0; $i < $nombre; ++$i) {
            $point = $alea->entierEntre(1, $total);
            foreach ($reste as $mot => $poidsDuMot) {
                $point -= $poidsDuMot;
                if ($point <= 0) {
                    $tires[] = (string) $mot;
                    $total -= $poidsDuMot;
                    unset($reste[$mot]);
                    break;
                }
            }
        }

        return $tires;
    }
}
