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

/** Lecture du journal : jamais plus que ce qui est garde. Aucun controle d'acces (voir `LireEvenementsSalleQuery`). */
final readonly class JournalSallePostgreSQLLoader implements JournalSalleLoader
{
    public function __construct(private Connection $connexion)
    {
    }

    public function lire(string $code, int $depuisSeq, \DateTimeImmutable $maintenant): ?JournalSalleDTO
    {
        $normalise = CodeSalle::essayer($code);
        if (null === $normalise) {
            return null;
        }

        $salle = $this->connexion->fetchAssociative(
            'SELECT s.id, s.derniere_seq FROM salle s WHERE s.code = :code AND s.expire_le > :maintenant',
            ['code' => $normalise->valeur(), 'maintenant' => InstantSql::versSql($maintenant)],
        );
        if (false === $salle) {
            return null;
        }

        $evenements = [];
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

        return new JournalSalleDTO(Colonne::entier($salle['derniere_seq']), $evenements);
    }
}
