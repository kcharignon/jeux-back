<?php

declare(strict_types=1);

namespace App\Salle\Infrastructure\Loader;

use App\Salle\Application\Loader\JournalSalleLoader;
use App\Salle\Application\Query\LireEvenementsSalle\EvenementSalleDTO;
use App\Salle\Application\Query\LireEvenementsSalle\JournalSalleDTO;
use App\Salle\Domain\Model\CodeSalle;
use App\Salle\Infrastructure\Repository\SallePostgreSQLRepository;
use App\Shared\Infrastructure\Persistance\Colonne;
use App\Shared\Infrastructure\Persistance\InstantSql;
use Doctrine\DBAL\Connection;

/** Lecture du journal : jamais plus que ce qui est garde, rien pour qui n'est pas membre. */
final readonly class JournalSallePostgreSQLLoader implements JournalSalleLoader
{
    public function __construct(private Connection $connexion)
    {
    }

    public function lire(string $code, string $joueurId, int $depuisSeq, \DateTimeImmutable $maintenant): ?JournalSalleDTO
    {
        $normalise = CodeSalle::essayer($code);
        if (null === $normalise) {
            return null;
        }

        $salle = $this->connexion->fetchAssociative(
            'SELECT s.id, s.derniere_seq, EXISTS (SELECT 1 FROM membre_salle m WHERE m.salle_id = s.id AND m.joueur_id = :joueur) AS est_membre
             FROM salle s WHERE s.code = :code AND s.expire_le > :maintenant',
            ['code' => $normalise->valeur(), 'joueur' => $joueurId, 'maintenant' => InstantSql::versSql($maintenant)],
        );
        if (false === $salle) {
            return null;
        }

        $evenements = [];
        if (true === $salle['est_membre']) {
            foreach ($this->connexion->fetchAllAssociative(
                'SELECT seq, type, donnees, cree_le FROM evenement_salle WHERE salle_id = :salle AND seq > :depuis ORDER BY seq LIMIT '.SallePostgreSQLRepository::EVENEMENTS_GARDES,
                ['salle' => Colonne::texte($salle['id']), 'depuis' => $depuisSeq],
            ) as $ligne) {
                /** @var array<string, mixed> $donnees */
                $donnees = json_decode(Colonne::texte($ligne['donnees']), true, 512, \JSON_THROW_ON_ERROR);
                $evenements[] = new EvenementSalleDTO(
                    Colonne::entier($ligne['seq']),
                    Colonne::texte($ligne['type']),
                    $donnees,
                    InstantSql::depuisSql(Colonne::texte($ligne['cree_le']))->format(\DATE_ATOM),
                );
            }
        }

        return new JournalSalleDTO(Colonne::entier($salle['derniere_seq']), true === $salle['est_membre'], $evenements);
    }
}
