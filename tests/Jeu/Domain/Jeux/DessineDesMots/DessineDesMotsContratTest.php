<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Domain\Jeux\DessineDesMots;

use App\Jeu\Domain\Interface\ReglesDuJeu;
use App\Jeu\Domain\Jeux\DessineDesMots\DessineDesMotsRegles;
use App\Jeu\Domain\Model\Action;
use App\Tests\Helper\Jeu\DictionnaireEnMemoire;
use App\Tests\Jeu\Domain\ContratDeReglesTestCase;

/** « Dessine des mots » passe le contrat commun a tous les jeux : rejeu identique, aucune fuite du mot, idempotence, bornes. */
final class DessineDesMotsContratTest extends ContratDeReglesTestCase
{
    public const MOTS = ['abricot', 'bouteille', 'cerisier', 'dauphin', 'elephant', 'fourchette', 'grenouille', 'hirondelle', 'iguane', 'jardinier', 'kangourou', 'libellule', 'moutarde', 'noisette', 'orchidee', 'papillon', 'quetsche', 'rhinoceros', 'saucisson', 'tournesol'];

    protected function regles(): ReglesDuJeu
    {
        return new DessineDesMotsRegles(new DictionnaireEnMemoire(array_fill_keys(self::MOTS, 1)));
    }

    protected function joueurs(int $nombre): array
    {
        return array_map(static fn (int $i): string => sprintf('JOUEUR%02d', $i), range(1, $nombre));
    }

    protected function prochaineAction(array $etat, int $numero, \DateTimeImmutable $maintenant): ?Action
    {
        $phase = $etat['phase'];
        $dessinateur = $etat['dessinateur'];
        self::assertIsString($dessinateur);
        $systeme = Action::systeme('temps-'.$numero, 'temps_ecoule');

        if ('choix' === $phase) {
            $propositions = $etat['propositions'];
            self::assertIsArray($propositions);

            // De temps en temps personne ne choisit : le premier mot est pris d'office.
            return 0 === $numero % 5 ? $systeme : new Action('choix-'.$numero, 'choisir_mot', $dessinateur, ['mot' => $propositions[1]]);
        }
        if ('dessin' === $phase) {
            $dessin = $etat['dessin'];
            self::assertIsArray($dessin);
            if (count($dessin) < 3) {
                $morceaux = [
                    ['op' => 'trait', 'id' => $numero, 'couleur' => 4, 'epaisseur' => 1, 'points' => [[10, 10], [40, 40]], 'fin' => true],
                    ['op' => 'forme', 'forme' => 'rond', 'x0' => 20, 'y0' => 20, 'x1' => 90, 'y1' => 80, 'couleur' => 11, 'epaisseur' => 2, 'plein' => true],
                    ['op' => 'remplir', 'x' => 30, 'y' => 30, 'couleur' => 6],
                ];

                return new Action('dessin-'.$numero, 'dessiner', $dessinateur, $morceaux[count($dessin)]);
            }
            $actifs = $etat['joueurs'];
            $trouves = $etat['trouves'];
            $tentatives = $etat['tentatives'];
            self::assertIsArray($actifs);
            self::assertIsArray($trouves);
            self::assertIsArray($tentatives);
            $dejaTrouve = array_column($trouves, 'joueur');
            $devineurs = [];
            foreach ($actifs as $actif) {
                if (is_string($actif) && $actif !== $dessinateur && !in_array($actif, $dejaTrouve, true)) {
                    $devineurs[] = $actif;
                }
            }
            if ([] === $devineurs || 0 === $numero % 13) {
                return $systeme;
            }
            $devineur = $devineurs[0];
            self::assertIsString($devineur);
            $mot = $etat['mot'];
            self::assertIsString($mot);

            // Un mauvais essai d'abord, puis le bon.
            return new Action('devine-'.$numero, 'deviner', $devineur, ['texte' => [] === ($tentatives[$devineur] ?? []) ? 'xyz' : strtoupper($mot)]);
        }
        if ('revelation' === $phase) {
            return $systeme;
        }

        return null;
    }

    protected function secretsParJoueur(array $etat): array
    {
        $dessinateur = $etat['dessinateur'];
        self::assertIsString($dessinateur);

        return match ($etat['phase']) {
            'choix' => [$dessinateur => array_values(array_filter((array) $etat['propositions'], 'is_string'))],
            'dessin' => [$dessinateur => [is_string($etat['mot']) ? $etat['mot'] : '']],
            default => [],
        };
    }

    protected function actionIllegale(array $etat): Action
    {
        // Au debut, c'est le choix : un devineur ne devine pas encore, meme le dessinateur.
        $dessinateur = $etat['dessinateur'];
        self::assertIsString($dessinateur);

        return new Action('trop-tot', 'deviner', $dessinateur, ['texte' => 'abricot']);
    }
}
