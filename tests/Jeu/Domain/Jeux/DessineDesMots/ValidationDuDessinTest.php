<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Domain\Jeux\DessineDesMots;

use App\Jeu\Domain\Jeux\DessineDesMots\ValidationDuDessin;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValidationDuDessinTest extends TestCase
{
    /** @return iterable<string, array{array<string, mixed>}> */
    public static function actionsValides(): iterable
    {
        yield 'annuler' => [['op' => 'annuler']];
        yield 'remplir au coin' => [['op' => 'remplir', 'x' => 319, 'y' => 239, 'couleur' => 15]];
        yield 'forme' => [['op' => 'forme', 'forme' => 'triangle', 'x0' => 0, 'y0' => 0, 'x1' => 100, 'y1' => 50, 'couleur' => 0, 'epaisseur' => 3, 'plein' => false]];
        yield 'trait entier' => [['op' => 'trait', 'id' => 4, 'couleur' => 1, 'epaisseur' => 0, 'points' => [[0, 0], [5, 5]], 'fin' => false]];
        yield 'trait a identifiant texte' => [['op' => 'trait', 'id' => 'a-1', 'couleur' => 1, 'epaisseur' => 0, 'points' => [[1, 1]], 'fin' => true]];
    }

    /** @param array<string, mixed> $action */
    #[DataProvider('actionsValides')]
    public function testUneActionBienFormeeEstAcceptee(array $action): void
    {
        self::assertTrue(ValidationDuDessin::estValide($action));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function actionsInvalides(): iterable
    {
        yield 'sans op' => [[]];
        yield 'op inconnue' => [['op' => 'gomme']];
        yield 'annuler avec un champ en trop' => [['op' => 'annuler', 'x' => 1]];
        yield 'remplir hors grille (x)' => [['op' => 'remplir', 'x' => 320, 'y' => 0, 'couleur' => 1]];
        yield 'remplir hors grille (y)' => [['op' => 'remplir', 'x' => 0, 'y' => 240, 'couleur' => 1]];
        yield 'remplir negatif' => [['op' => 'remplir', 'x' => -1, 'y' => 0, 'couleur' => 1]];
        yield 'remplir decimal' => [['op' => 'remplir', 'x' => 1.5, 'y' => 0, 'couleur' => 1]];
        yield 'remplir couleur 16' => [['op' => 'remplir', 'x' => 0, 'y' => 0, 'couleur' => 16]];
        yield 'remplir coordonnee texte' => [['op' => 'remplir', 'x' => '3', 'y' => 0, 'couleur' => 1]];
        yield 'forme inconnue' => [['op' => 'forme', 'forme' => 'etoile', 'x0' => 0, 'y0' => 0, 'x1' => 1, 'y1' => 1, 'couleur' => 1, 'epaisseur' => 1, 'plein' => true]];
        yield 'forme epaisseur 4' => [['op' => 'forme', 'forme' => 'rond', 'x0' => 0, 'y0' => 0, 'x1' => 1, 'y1' => 1, 'couleur' => 1, 'epaisseur' => 4, 'plein' => true]];
        yield 'forme plein pas booleen' => [['op' => 'forme', 'forme' => 'rond', 'x0' => 0, 'y0' => 0, 'x1' => 1, 'y1' => 1, 'couleur' => 1, 'epaisseur' => 1, 'plein' => 1]];
        yield 'forme sans x1' => [['op' => 'forme', 'forme' => 'rond', 'x0' => 0, 'y0' => 0, 'y1' => 1, 'couleur' => 1, 'epaisseur' => 1, 'plein' => true]];
        yield 'trait sans points' => [['op' => 'trait', 'id' => 1, 'couleur' => 1, 'epaisseur' => 1, 'points' => [], 'fin' => true]];
        yield 'trait point hors grille' => [['op' => 'trait', 'id' => 1, 'couleur' => 1, 'epaisseur' => 1, 'points' => [[0, 0], [320, 0]], 'fin' => true]];
        yield 'trait point a trois valeurs' => [['op' => 'trait', 'id' => 1, 'couleur' => 1, 'epaisseur' => 1, 'points' => [[0, 0, 0]], 'fin' => true]];
        yield 'trait points pas une liste' => [['op' => 'trait', 'id' => 1, 'couleur' => 1, 'epaisseur' => 1, 'points' => 'x', 'fin' => true]];
        yield 'trait id vide' => [['op' => 'trait', 'id' => '', 'couleur' => 1, 'epaisseur' => 1, 'points' => [[0, 0]], 'fin' => true]];
        yield 'trait id negatif' => [['op' => 'trait', 'id' => -1, 'couleur' => 1, 'epaisseur' => 1, 'points' => [[0, 0]], 'fin' => true]];
        yield 'trait id trop long' => [['op' => 'trait', 'id' => str_repeat('a', 25), 'couleur' => 1, 'epaisseur' => 1, 'points' => [[0, 0]], 'fin' => true]];
        yield 'trait fin pas booleen' => [['op' => 'trait', 'id' => 1, 'couleur' => 1, 'epaisseur' => 1, 'points' => [[0, 0]], 'fin' => 'oui']];
        yield 'trait 501 points' => [['op' => 'trait', 'id' => 1, 'couleur' => 1, 'epaisseur' => 1, 'points' => array_fill(0, 501, [1, 1]), 'fin' => true]];
        yield 'trait avec champ en trop' => [['op' => 'trait', 'id' => 1, 'couleur' => 1, 'epaisseur' => 1, 'points' => [[0, 0]], 'fin' => true, 'extra' => 1]];
    }

    /** @param array<string, mixed> $action */
    #[DataProvider('actionsInvalides')]
    public function testUneActionMalFormeeOuHorsBornesEstRefusee(array $action): void
    {
        self::assertFalse(ValidationDuDessin::estValide($action));
    }

    public function testUnMorceauDe500PointsPasse(): void
    {
        self::assertTrue(ValidationDuDessin::estValide(['op' => 'trait', 'id' => 1, 'couleur' => 1, 'epaisseur' => 1, 'points' => array_fill(0, 500, [1, 1]), 'fin' => true]));
    }
}
