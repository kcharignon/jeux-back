<?php

declare(strict_types=1);

namespace App\Jeu\Domain\Jeux\DessineDesMots;

use App\Jeu\Domain\Exception\PartieException;
use App\Jeu\Domain\Interface\ReglesDuJeu;
use App\Jeu\Domain\Model\Action;
use App\Jeu\Domain\Model\EvenementDeJeu;
use App\Jeu\Domain\Model\Transition;
use App\Shared\Domain\Interface\RandomSource;

/**
 * « Dessine des mots » (docs/jeux/dessine-des-mots.md, ADR 0012) : chacun son tour, un joueur choisit un mot parmi trois et le
 * dessine en 30 s, les autres le devinent ; plus on devine vite, plus on gagne, et le dessinateur gagne avec eux.
 *
 * Règles PURES : le temps arrive par l'instant passé (et se lit dans l'état en millisecondes), l'aléa par `RandomSource`, les
 * mots par le port `Dictionnaire`. Phases d'une manche : `choix` (15 s), `dessin` (30 s), `revelation` (6 s) ; `fin` quand
 * chacun a dessiné ou qu'il reste moins de deux joueurs. Le serveur emet `temps_ecoule` (action système) à chaque échéance.
 *
 * Actions : `choisir_mot {mot}`, `dessiner {…action de dessin}`, `deviner {texte}` (joueurs) ; `temps_ecoule` et
 * `joueur_parti {joueur}` (système). Le mot n'est dans aucune vue ni aucun événement public avant `revelation`.
 *
 * @phpstan-type Etat array<string, mixed>
 */
final class DessineDesMotsRegles implements ReglesDuJeu
{
    public const IDENTIFIANT = 'dessine-des-mots';
    private const MOTS_PROPOSES = 3;
    private const TENTATIVES_MAX = 100;
    private const TEXTE_MAX = 60;

    public function __construct(private readonly Dictionnaire $dictionnaire)
    {
    }

    public function identifiant(): string
    {
        return self::IDENTIFIANT;
    }

    public function nom(): string
    {
        return 'Dessine des mots';
    }

    public function joueursMin(): int
    {
        return 2;
    }

    public function joueursMax(): int
    {
        return 8;
    }

    public function etatInitial(array $joueurs, RandomSource $alea, \DateTimeImmutable $maintenant): Transition
    {
        $etat = [
            'ordre' => $joueurs,
            'joueurs' => $joueurs,
            'scores' => array_fill_keys($joueurs, 0),
            'manche' => -1,
            'phase' => 'choix',
            'dessinateur' => '',
            'propositions' => [],
            'mot' => '',
            'echeanceMs' => 0,
            'debutDessinMs' => 0,
            'trouves' => [],
            'tentatives' => [],
            'dessin' => [],
            'traits' => [],
            'traitsFermes' => [],
            'pointsDeLaManche' => [],
            'termine' => false,
        ];

        return $this->mancheSuivante($etat, $alea, self::ms($maintenant));
    }

    public function appliquer(array $etat, Action $action, RandomSource $alea, \DateTimeImmutable $maintenant): Transition
    {
        $maintenantMs = self::ms($maintenant);

        return match ($action->type) {
            'temps_ecoule' => $this->tempsEcoule($etat, $action, $alea, $maintenantMs),
            'joueur_parti' => $this->joueurParti($etat, $action, $alea, $maintenantMs),
            'choisir_mot' => $this->choisirMot($etat, $action, $maintenantMs),
            'dessiner' => $this->dessiner($etat, $action),
            'deviner' => $this->deviner($etat, $action, $maintenantMs),
            default => throw PartieException::actionIllegale(),
        };
    }

    public function vuePour(array $etat, string $joueur): array
    {
        $phase = self::texte($etat, 'phase');
        $dessinateur = self::texte($etat, 'dessinateur');
        $mot = self::texte($etat, 'mot');
        $estDessinateur = $joueur === $dessinateur && 'fin' !== $phase;
        $trouves = self::ceuxQuiOntTrouve($etat);
        $scores = self::tableau($etat, 'scores');
        $actifs = self::liste($etat, 'joueurs');

        // Le mot : au dessinateur des qu'il l'a choisi, a tous a la revelation, a personne d'autre avant.
        $motVisible = ('dessin' === $phase && $estDessinateur) || 'revelation' === $phase ? $mot : null;
        $mesTentatives = self::tableau(self::tableau($etat, 'tentatives'), $joueur);

        return [
            'role' => $estDessinateur ? 'dessinateur' : (in_array($joueur, $actifs, true) ? 'devineur' : 'spectateur'),
            'phase' => $phase,
            'manche' => self::entier($etat, 'manche') + 1,
            'manches' => count(self::liste($etat, 'ordre')),
            'dessinateur' => 'fin' === $phase ? null : $dessinateur,
            'echeanceMs' => true === ($etat['termine'] ?? false) ? null : self::entier($etat, 'echeanceMs'),
            'joueurs' => array_map(
                static fn (string $id): array => ['id' => $id, 'points' => self::entier($scores, $id), 'aTrouve' => in_array($id, $trouves, true)],
                $actifs,
            ),
            'propositions' => 'choix' === $phase && $estDessinateur ? self::liste($etat, 'propositions') : null,
            'mot' => $motVisible,
            'indice' => 'dessin' === $phase && '' !== $mot ? self::indice($mot) : null,
            'dessin' => self::tableau($etat, 'dessin'),
            'mesTentatives' => array_values($mesTentatives),
            'points' => 'revelation' === $phase ? self::tableau($etat, 'pointsDeLaManche') : null,
            'classement' => 'fin' === $phase ? $this->classement($etat) : null,
        ];
    }

    public function estTerminee(array $etat): bool
    {
        return true === ($etat['termine'] ?? false);
    }

    public function classement(array $etat): array
    {
        $scores = self::tableau($etat, 'scores');
        $ordre = self::liste($etat, 'ordre');
        $classement = [];
        foreach (self::liste($etat, 'joueurs') as $joueur) {
            $classement[] = ['joueur' => $joueur, 'points' => self::entier($scores, $joueur)];
        }
        // `usort` est stable : a egalite de points, l'ordre d'arrivee departage.
        usort($classement, static fn (array $a, array $b): int => [$b['points'], array_search($a['joueur'], $ordre, true)] <=> [$a['points'], array_search($b['joueur'], $ordre, true)]);

        return $classement;
    }

    public function echeance(array $etat): ?\DateTimeImmutable
    {
        if ($this->estTerminee($etat)) {
            return null;
        }
        // A la milliseconde : une echeance arrondie a la seconde en dessous ferait emettre `temps_ecoule` trop tot (refuse).
        $ms = self::entier($etat, 'echeanceMs');

        return (new \DateTimeImmutable('@'.intdiv($ms, 1000)))->modify(sprintf('+%d milliseconds', $ms % 1000));
    }

    /** @param array<string, mixed> $etat */
    private function tempsEcoule(array $etat, Action $action, RandomSource $alea, int $maintenantMs): Transition
    {
        if (!$action->estSysteme() || $maintenantMs < self::entier($etat, 'echeanceMs')) {
            throw PartieException::actionIllegale();
        }

        return match (self::texte($etat, 'phase')) {
            // Personne n'a choisi a temps : le premier mot est pris d'office (son poids n'augmente pas).
            'choix' => $this->demarrerLeDessin($etat, self::liste($etat, 'propositions')[0], true, $maintenantMs),
            'dessin' => $this->reveler($etat, $maintenantMs),
            'revelation' => $this->mancheSuivante($etat, $alea, $maintenantMs),
            default => throw PartieException::actionIllegale(),
        };
    }

    /** @param array<string, mixed> $etat */
    private function joueurParti(array $etat, Action $action, RandomSource $alea, int $maintenantMs): Transition
    {
        $parti = $action->donnees['joueur'] ?? null;
        if (!$action->estSysteme() || !is_string($parti) || !in_array($parti, self::liste($etat, 'joueurs'), true)) {
            throw PartieException::actionIllegale();
        }

        $etat['joueurs'] = array_values(array_diff(self::liste($etat, 'joueurs'), [$parti]));
        $evenements = [new EvenementDeJeu('joueur.parti', ['joueur' => $parti])];
        $phase = self::texte($etat, 'phase');

        if (count(self::liste($etat, 'joueurs')) < 2) {
            return $this->terminer($etat, $evenements);
        }
        if ($parti === self::texte($etat, 'dessinateur') && in_array($phase, ['choix', 'dessin'], true)) {
            // Le dessinateur part : les points deja gagnes restent acquis ; sans dessin commence, on passe a la manche suivante.
            $suite = 'dessin' === $phase ? $this->reveler($etat, $maintenantMs) : $this->mancheSuivante($etat, $alea, $maintenantMs);

            return new Transition($suite->etat, [...$evenements, ...$suite->evenements]);
        }
        if ('dessin' === $phase && $this->tousOntTrouve($etat)) {
            $suite = $this->reveler($etat, $maintenantMs);

            return new Transition($suite->etat, [...$evenements, ...$suite->evenements]);
        }

        return new Transition($etat, $evenements);
    }

    /** @param array<string, mixed> $etat */
    private function choisirMot(array $etat, Action $action, int $maintenantMs): Transition
    {
        $mot = $action->donnees['mot'] ?? null;
        if ('choix' !== self::texte($etat, 'phase') || $action->joueur !== self::texte($etat, 'dessinateur')) {
            throw PartieException::actionIllegale();
        }
        if (!is_string($mot) || !in_array($mot, self::liste($etat, 'propositions'), true)) {
            throw PartieException::actionIllegale();
        }

        return $this->demarrerLeDessin($etat, $mot, false, $maintenantMs);
    }

    /** @param array<string, mixed> $etat */
    private function dessiner(array $etat, Action $action): Transition
    {
        if ('dessin' !== self::texte($etat, 'phase') || $action->joueur !== self::texte($etat, 'dessinateur')) {
            throw PartieException::actionIllegale();
        }
        $dessin = $action->donnees;
        if (!ValidationDuDessin::estValide($dessin)) {
            throw PartieException::actionIllegale();
        }

        $actions = self::tableau($etat, 'dessin');
        if (count($actions) >= ValidationDuDessin::ACTIONS_PAR_MANCHE) {
            throw PartieException::actionIllegale();
        }

        if ('trait' === $dessin['op']) {
            $etat = $this->compterLeTrait($etat, $dessin);
        }
        $actions[] = $dessin;
        $etat['dessin'] = $actions;

        return new Transition($etat, [new EvenementDeJeu('dessin.action', ['index' => count($actions) - 1, 'action' => $dessin])]);
    }

    /**
     * Plafonne le trait (500 points) et la manche (4 000 points) ; un trait ferme ne reprend pas.
     *
     * @param array<string, mixed> $etat
     * @param array<string, mixed> $trait
     *
     * @return array<string, mixed>
     */
    private function compterLeTrait(array $etat, array $trait): array
    {
        $cle = (string) (is_scalar($trait['id'] ?? null) ? $trait['id'] : '');
        $points = is_array($trait['points'] ?? null) ? count($trait['points']) : 0;
        $traits = self::tableau($etat, 'traits');
        $fermes = self::liste($etat, 'traitsFermes');
        $dejaCompte = self::entier($traits, $cle);

        if (in_array($cle, $fermes, true) || $dejaCompte + $points > ValidationDuDessin::POINTS_PAR_TRAIT || array_sum($traits) + $points > ValidationDuDessin::POINTS_PAR_MANCHE) {
            throw PartieException::actionIllegale();
        }

        $traits[$cle] = $dejaCompte + $points;
        $etat['traits'] = $traits;
        if (true === ($trait['fin'] ?? false)) {
            $fermes[] = $cle;
            $etat['traitsFermes'] = $fermes;
        }

        return $etat;
    }

    /** @param array<string, mixed> $etat */
    private function deviner(array $etat, Action $action, int $maintenantMs): Transition
    {
        $joueur = $action->joueur ?? '';
        if ('dessin' !== self::texte($etat, 'phase')) {
            throw PartieException::actionIllegale();
        }
        if ($joueur === self::texte($etat, 'dessinateur') || !in_array($joueur, self::liste($etat, 'joueurs'), true)) {
            throw PartieException::pasDevineur();
        }
        $texte = $action->donnees['texte'] ?? null;
        $dejaTrouve = in_array($joueur, self::ceuxQuiOntTrouve($etat), true);
        $tentatives = self::tableau(self::tableau($etat, 'tentatives'), $joueur);
        if ($dejaTrouve || !is_string($texte) || '' === trim($texte) || mb_strlen($texte) > self::TEXTE_MAX || !mb_check_encoding($texte, 'UTF-8') || count($tentatives) >= self::TENTATIVES_MAX) {
            throw PartieException::actionIllegale();
        }

        $trouve = NormalisationDesMots::cle($texte) === NormalisationDesMots::cle(self::texte($etat, 'mot'));
        $tentatives[] = ['texte' => trim($texte), 'trouve' => $trouve];
        $etat['tentatives'] = [...self::tableau($etat, 'tentatives'), $joueur => $tentatives];
        // Seul le devineur voit sa tentative et son verdict ; tout le monde sait seulement QUI a trouve.
        $evenements = [new EvenementDeJeu('tentative.resultat', ['texte' => trim($texte), 'trouve' => $trouve], $joueur)];

        if ($trouve) {
            $points = Bareme::pointsDuDevineur($maintenantMs - self::entier($etat, 'debutDessinMs'));
            $etat['trouves'] = [...self::tableau($etat, 'trouves'), ['joueur' => $joueur, 'points' => $points]];
            $evenements[] = new EvenementDeJeu('joueur.a_trouve', ['joueur' => $joueur]);
            if ($this->tousOntTrouve($etat)) {
                $suite = $this->reveler($etat, $maintenantMs);

                return new Transition($suite->etat, [...$evenements, ...$suite->evenements]);
            }
        }

        return new Transition($etat, $evenements);
    }

    /** @param array<string, mixed> $etat */
    private function demarrerLeDessin(array $etat, string $mot, bool $automatique, int $maintenantMs): Transition
    {
        $etat['phase'] = 'dessin';
        $etat['mot'] = $mot;
        $etat['propositions'] = [];
        $etat['debutDessinMs'] = $maintenantMs;
        $etat['echeanceMs'] = $maintenantMs + Bareme::DUREE_DESSIN_MS;

        return new Transition($etat, [
            // Prive au dessinateur : c'est ce que le serveur lit pour compter le choix (jamais un choix d'office).
            new EvenementDeJeu('mot.choisi', ['mot' => $mot, 'automatique' => $automatique], self::texte($etat, 'dessinateur')),
            new EvenementDeJeu('phase.dessin', ['echeanceMs' => $etat['echeanceMs'], 'indice' => self::indice($mot)]),
        ]);
    }

    /** @param array<string, mixed> $etat */
    private function reveler(array $etat, int $maintenantMs): Transition
    {
        $scores = self::tableau($etat, 'scores');
        $pointsDeLaManche = self::pointsDesTrouveurs($etat);
        $gagnesParLesDevineurs = array_values($pointsDeLaManche);
        $dessinateur = self::texte($etat, 'dessinateur');
        $pointsDuDessinateur = Bareme::pointsDuDessinateur($gagnesParLesDevineurs);
        $pointsDeLaManche[$dessinateur] = $pointsDuDessinateur;
        foreach ($pointsDeLaManche as $joueur => $points) {
            $scores[$joueur] = self::entier($scores, $joueur) + $points;
        }

        $etat['scores'] = $scores;
        $etat['pointsDeLaManche'] = $pointsDeLaManche;
        $etat['phase'] = 'revelation';
        $etat['echeanceMs'] = $maintenantMs + Bareme::DUREE_REVELATION_MS;

        return new Transition($etat, [new EvenementDeJeu('manche.revelation', [
            'mot' => self::texte($etat, 'mot'),
            'points' => $pointsDeLaManche,
            'scores' => $scores,
            'echeanceMs' => $etat['echeanceMs'],
        ])]);
    }

    /** @param array<string, mixed> $etat */
    private function mancheSuivante(array $etat, RandomSource $alea, int $maintenantMs): Transition
    {
        // Le prochain dessinateur est le suivant dans l'ordre d'arrivee qui est encore la ; personne : la partie est finie.
        $ordre = self::liste($etat, 'ordre');
        $actifs = self::liste($etat, 'joueurs');
        $manche = self::entier($etat, 'manche') + 1;
        while ($manche < count($ordre) && !in_array($ordre[$manche], $actifs, true)) {
            ++$manche;
        }
        if ($manche >= count($ordre) || count($actifs) < 2) {
            return $this->terminer($etat, []);
        }

        $propositions = TirageDeMots::tirer($this->dictionnaire->poids(), self::MOTS_PROPOSES, $alea);
        $etat = [
            ...$etat,
            'manche' => $manche,
            'phase' => 'choix',
            'dessinateur' => $ordre[$manche],
            'propositions' => $propositions,
            'mot' => '',
            'echeanceMs' => $maintenantMs + Bareme::DUREE_CHOIX_MS,
            'debutDessinMs' => 0,
            'trouves' => [],
            'tentatives' => [],
            'dessin' => [],
            'traits' => [],
            'traitsFermes' => [],
            'pointsDeLaManche' => [],
        ];

        return new Transition($etat, [
            new EvenementDeJeu('manche.commence', ['manche' => $manche + 1, 'manches' => count($ordre), 'dessinateur' => $ordre[$manche], 'echeanceMs' => $etat['echeanceMs']]),
            new EvenementDeJeu('mots.proposes', ['mots' => $propositions], $ordre[$manche]),
        ]);
    }

    /**
     * @param array<string, mixed> $etat
     * @param list<EvenementDeJeu> $evenements
     */
    private function terminer(array $etat, array $evenements): Transition
    {
        $etat['termine'] = true;
        $etat['phase'] = 'fin';
        $etat['mot'] = '';
        $etat['propositions'] = [];
        $classement = $this->classement($etat);

        return new Transition($etat, [...$evenements, new EvenementDeJeu('partie.terminee', ['classement' => $classement])]);
    }

    /** @param array<string, mixed> $etat */
    private function tousOntTrouve(array $etat): bool
    {
        $devineurs = array_diff(self::liste($etat, 'joueurs'), [self::texte($etat, 'dessinateur')]);
        return [] === array_diff($devineurs, self::ceuxQuiOntTrouve($etat));
    }

    /**
     * @param array<string, mixed> $etat
     *
     * @return list<string> les joueurs qui ont trouve le mot de la manche, dans l'ordre
     */
    private static function ceuxQuiOntTrouve(array $etat): array
    {
        return array_keys(self::pointsDesTrouveurs($etat));
    }

    /**
     * @param array<string, mixed> $etat
     *
     * @return array<string, int> les points de chaque devineur qui a trouve, dans l'ordre ou ils ont trouve
     */
    private static function pointsDesTrouveurs(array $etat): array
    {
        $points = [];
        foreach (self::tableau($etat, 'trouves') as $trouve) {
            if (is_array($trouve) && is_string($trouve['joueur'] ?? null)) {
                $points[$trouve['joueur']] = self::entier($trouve, 'points');
            }
        }

        return $points;
    }

    /** Un `_` par lettre, le trait d'union a sa place : `jet-ski` donne `___-___`. */
    private static function indice(string $mot): string
    {
        return implode('', array_map(static fn (string $lettre): string => '-' === $lettre ? '-' : '_', mb_str_split($mot)));
    }

    private static function ms(\DateTimeImmutable $instant): int
    {
        return $instant->getTimestamp() * 1000 + intdiv((int) $instant->format('u'), 1000);
    }

    /** @param array<array-key, mixed> $etat */
    private static function texte(array $etat, string $cle): string
    {
        $valeur = $etat[$cle] ?? '';

        return is_string($valeur) ? $valeur : '';
    }

    /** @param array<array-key, mixed> $etat */
    private static function entier(array $etat, string $cle): int
    {
        $valeur = $etat[$cle] ?? 0;

        return is_int($valeur) ? $valeur : 0;
    }

    /**
     * @param array<array-key, mixed> $etat
     *
     * @return list<string>
     */
    private static function liste(array $etat, string $cle): array
    {
        $valeur = $etat[$cle] ?? [];

        return is_array($valeur) ? array_values(array_filter($valeur, 'is_string')) : [];
    }

    /**
     * @param array<array-key, mixed> $etat
     *
     * @return array<array-key, mixed>
     */
    private static function tableau(array $etat, string $cle): array
    {
        $valeur = $etat[$cle] ?? [];

        return is_array($valeur) ? $valeur : [];
    }
}
