<?php

declare(strict_types=1);

namespace App\Salle\Infrastructure\Loader;

use App\Salle\Application\Loader\SalleLoader;
use App\Salle\Application\Query\LireSalle\JoueurDansSalleDTO;
use App\Salle\Application\Query\LireSalle\PartieEnCoursDTO;
use App\Salle\Application\Query\LireSalle\SalleDTO;
use App\Salle\Domain\Model\CodeSalle;
use App\Shared\Infrastructure\Persistance\Colonne;
use App\Shared\Infrastructure\Persistance\InstantSql;
use Doctrine\DBAL\Connection;

/** Lecture pour affichage : une jointure, l'ordre d'arrivee, une salle expiree n'existe pas, jamais d'identifiant de joueur dans le resultat. */
final readonly class SallePostgreSQLLoader implements SalleLoader
{
    private const SELECTION = 'SELECT s.code, s.capacite, s.expire_le, s.derniere_seq, s.partie_jeu, s.partie_id, m.id_public, m.pseudo, m.est_hote, (m.joueur_id = :joueur) AS est_moi
        FROM salle s JOIN membre_salle m ON m.salle_id = s.id';

    public function __construct(private Connection $connexion)
    {
    }

    public function lireParCode(string $code, string $joueurId, \DateTimeImmutable $maintenant): ?SalleDTO
    {
        $normalise = CodeSalle::essayer($code);
        if (null === $normalise) {
            return null;
        }

        return $this->lire(
            self::SELECTION.' WHERE s.code = :code AND s.expire_le > :maintenant ORDER BY m.ordre',
            ['code' => $normalise->valeur(), 'joueur' => $joueurId, 'maintenant' => InstantSql::versSql($maintenant)],
        );
    }

    public function lireCourante(string $joueurId, \DateTimeImmutable $maintenant): ?SalleDTO
    {
        return $this->lire(
            self::SELECTION.' WHERE s.expire_le > :maintenant
                AND s.id = (SELECT salle_id FROM membre_salle WHERE joueur_id = :joueur) ORDER BY m.ordre',
            ['joueur' => $joueurId, 'maintenant' => InstantSql::versSql($maintenant)],
        );
    }

    /** @param array<string, string> $parametres */
    private function lire(string $sql, array $parametres): ?SalleDTO
    {
        $lignes = $this->connexion->fetchAllAssociative($sql, $parametres);
        if ([] === $lignes) {
            return null;
        }

        $joueurs = [];
        foreach ($lignes as $ligne) {
            $joueurs[] = new JoueurDansSalleDTO(Colonne::texte($ligne['id_public']), Colonne::texte($ligne['pseudo']), true === $ligne['est_hote'], true === $ligne['est_moi']);
        }

        return new SalleDTO(
            trim(Colonne::texte($lignes[0]['code'])),
            Colonne::entier($lignes[0]['capacite']),
            InstantSql::depuisSql(Colonne::texte($lignes[0]['expire_le']))->format(\DATE_ATOM),
            Colonne::entier($lignes[0]['derniere_seq']),
            $joueurs,
            null === $lignes[0]['partie_id'] ? null : new PartieEnCoursDTO(Colonne::texte($lignes[0]['partie_jeu']), Colonne::texte($lignes[0]['partie_id'])),
        );
    }
}
