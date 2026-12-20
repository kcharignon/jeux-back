<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Domain;

use App\Jeu\Domain\Interface\ReglesDuJeu;
use App\Jeu\Domain\Model\Action;
use App\Tests\Helper\Jeu\MiniJeuDeComptage;

/** Le mini-jeu de test passe le contrat commun : c'est ce qui prouve que le contrat tient sans le vrai jeu. */
final class MiniJeuContratTest extends ContratDeReglesTestCase
{
    protected function regles(): ReglesDuJeu
    {
        return new MiniJeuDeComptage();
    }

    protected function joueurs(int $nombre): array
    {
        return array_map(static fn (int $i): string => sprintf('JOUEUR%02d', $i), range(1, $nombre));
    }

    protected function prochaineAction(array $etat, int $numero, \DateTimeImmutable $maintenant): Action
    {
        // Tous les quatre coups, personne ne joue : le serveur passe le tour.
        if (0 === $numero % 4) {
            return Action::systeme('temps-'.$numero, 'temps_ecoule');
        }
        $joueurs = $etat['joueurs'];
        self::assertIsArray($joueurs);
        $tour = $etat['tour'];
        self::assertIsInt($tour);
        $joueur = $joueurs[$tour];
        self::assertIsString($joueur);

        return new Action('coup-'.$numero, 'ajouter', $joueur, ['valeur' => 1 + $numero % 3]);
    }

    protected function secretsParJoueur(array $etat): array
    {
        return MiniJeuDeComptage::secretsParJoueur($etat);
    }

    /** @param array<string, mixed> $etat */
    protected function actionIllegale(array $etat): Action
    {
        // Le deuxieme joueur ne joue pas au premier tour.
        $joueurs = $etat['joueurs'];
        self::assertIsArray($joueurs);
        $deuxieme = $joueurs[1];
        self::assertIsString($deuxieme);

        return new Action('trop-tot', 'ajouter', $deuxieme, ['valeur' => 1]);
    }
}
