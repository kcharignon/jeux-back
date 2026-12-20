<?php

declare(strict_types=1);

namespace App\Tests\Helper\Jeu;

use App\Jeu\Domain\Exception\PartieException;
use App\Jeu\Domain\Interface\ReglesDuJeu;
use App\Jeu\Domain\Model\Action;
use App\Jeu\Domain\Model\EvenementDeJeu;
use App\Jeu\Domain\Model\Transition;
use App\Shared\Domain\Interface\RandomSource;

/**
 * Un mini-jeu pour tester la mecanique commune (ADR 0004), sans rien du jeu reel : chacun son tour ajoute 1 a 3 au total,
 * qui atteint 10 gagne. Chaque joueur recoit un secret tire au hasard (visible de lui seul) ; 30 s par tour, au-dela le
 * serveur passe le tour (`temps_ecoule`). Il exerce l'alea, la vue privee, les evenements prives et les echeances.
 */
final class MiniJeuDeComptage implements ReglesDuJeu
{
    public const DELAI_MS = 30_000;
    public const CIBLE = 10;

    public function identifiant(): string
    {
        return 'comptage';
    }

    public function nom(): string
    {
        return 'Comptage';
    }

    public function joueursMin(): int
    {
        return 2;
    }

    public function joueursMax(): int
    {
        return 4;
    }

    public function etatInitial(array $joueurs, RandomSource $alea, \DateTimeImmutable $maintenant): Transition
    {
        $secrets = [];
        $points = [];
        $evenements = [];
        foreach ($joueurs as $joueur) {
            $secrets[$joueur] = sprintf('jeton-%d-%s', $alea->entierEntre(100_000, 999_999), $joueur);
            $points[$joueur] = 0;
            $evenements[] = new EvenementDeJeu('secret.recu', ['secret' => $secrets[$joueur]], $joueur);
        }

        return new Transition([
            'joueurs' => $joueurs,
            'tour' => 0,
            'total' => 0,
            'secrets' => $secrets,
            'points' => $points,
            'termine' => false,
            'echeanceMs' => self::enMs($maintenant) + self::DELAI_MS,
        ], [...$evenements, new EvenementDeJeu('partie.commencee', ['joueurs' => $joueurs])]);
    }

    public function appliquer(array $etat, Action $action, RandomSource $alea, \DateTimeImmutable $maintenant): Transition
    {
        $joueurs = $this->liste($etat['joueurs']);
        $tour = $this->entier($etat['tour']);
        $total = $this->entier($etat['total']);

        if ('temps_ecoule' === $action->type) {
            if (!$action->estSysteme() || self::enMs($maintenant) < $this->entier($etat['echeanceMs'])) {
                throw PartieException::actionIllegale();
            }
            $etat['tour'] = ($tour + 1) % count($joueurs);
            $etat['echeanceMs'] = self::enMs($maintenant) + self::DELAI_MS;

            return new Transition($etat, [new EvenementDeJeu('tour.passe', ['joueur' => $joueurs[$etat['tour']]])]);
        }

        $valeur = $action->donnees['valeur'] ?? null;
        if ('ajouter' !== $action->type || $action->joueur !== $joueurs[$tour] || !is_int($valeur) || $valeur < 1 || $valeur > 3) {
            throw PartieException::actionIllegale();
        }

        $total += $valeur;
        $etat['total'] = $total;
        $evenements = [new EvenementDeJeu('compte.ajoute', ['joueur' => $action->joueur, 'total' => $total])];
        if ($total >= self::CIBLE) {
            $points = is_array($etat['points']) ? $etat['points'] : [];
            $points[$action->joueur] = self::CIBLE;
            $etat['termine'] = true;
            $etat['points'] = $points;
            $evenements[] = new EvenementDeJeu('partie.terminee', ['gagnant' => $action->joueur]);
        } else {
            $etat['tour'] = ($tour + 1) % count($joueurs);
            $etat['echeanceMs'] = self::enMs($maintenant) + self::DELAI_MS;
        }

        return new Transition($etat, $evenements);
    }

    public function vuePour(array $etat, string $joueur): array
    {
        $joueurs = $this->liste($etat['joueurs']);
        $secrets = is_array($etat['secrets']) ? $etat['secrets'] : [];

        return [
            'joueurs' => $joueurs,
            'total' => $etat['total'],
            'auTourDe' => $joueurs[$this->entier($etat['tour'])],
            'termine' => $etat['termine'],
            // Le secret est celui du demandeur seulement ; un spectateur n'en a pas.
            'monSecret' => $secrets[$joueur] ?? null,
        ];
    }

    public function estTerminee(array $etat): bool
    {
        return true === $etat['termine'];
    }

    public function classement(array $etat): array
    {
        $points = is_array($etat['points']) ? $etat['points'] : [];
        $classement = [];
        foreach ($this->liste($etat['joueurs']) as $joueur) {
            $classement[] = ['joueur' => $joueur, 'points' => $this->entier($points[$joueur] ?? 0)];
        }
        // `usort` est stable en PHP 8 : a egalite, l'ordre d'arrivee departage.
        usort($classement, static fn (array $a, array $b): int => $b['points'] <=> $a['points']);

        return $classement;
    }

    public function echeance(array $etat): ?\DateTimeImmutable
    {
        return true === $etat['termine'] ? null : new \DateTimeImmutable('@'.intdiv($this->entier($etat['echeanceMs']), 1000));
    }

    /**
     * Les secrets de chaque joueur, pour le test de contrat « aucune fuite ».
     *
     * @param array<string, mixed> $etat
     *
     * @return array<string, list<string>>
     */
    public static function secretsParJoueur(array $etat): array
    {
        $secrets = [];
        foreach (is_array($etat['secrets']) ? $etat['secrets'] : [] as $joueur => $secret) {
            $secrets[(string) $joueur] = [is_string($secret) ? $secret : ''];
        }

        return $secrets;
    }

    private static function enMs(\DateTimeImmutable $instant): int
    {
        return $instant->getTimestamp() * 1000;
    }

    /** @return list<string> */
    private function liste(mixed $valeur): array
    {
        return is_array($valeur) ? array_values(array_map(static fn (mixed $v): string => is_string($v) ? $v : '', $valeur)) : [];
    }

    private function entier(mixed $valeur): int
    {
        return is_int($valeur) ? $valeur : 0;
    }
}
