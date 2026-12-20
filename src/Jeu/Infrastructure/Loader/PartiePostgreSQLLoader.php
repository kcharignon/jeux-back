<?php

declare(strict_types=1);

namespace App\Jeu\Infrastructure\Loader;

use App\Jeu\Application\Loader\PartieLoader;
use App\Jeu\Application\Query\LirePartie\EvenementPartieDTO;
use App\Jeu\Application\Query\LirePartie\PartieBruteDTO;
use App\Jeu\Application\Query\ListerPartiesEchues\PartieEchueDTO;
use App\Shared\Infrastructure\Persistance\Colonne;
use App\Shared\Infrastructure\Persistance\InstantSql;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/** SQL direct. L'etat complet (secret) ne quitte pas l'Application : la requete le transforme en vue pour un membre. */
final readonly class PartiePostgreSQLLoader implements PartieLoader
{
    public function __construct(private Connection $connexion)
    {
    }

    public function lire(string $partieId): ?PartieBruteDTO
    {
        // Un identifiant mal forme n'est pas une erreur de base : la partie n'existe pas.
        if (1 !== preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $partieId)) {
            return null;
        }
        $ligne = $this->connexion->fetchAssociative('SELECT id, jeu, derniere_seq, terminee, etat FROM partie WHERE id = :id', ['id' => $partieId]);
        if (false === $ligne) {
            return null;
        }

        /** @var array<string, mixed> $etat */
        $etat = json_decode(Colonne::texte($ligne['etat']), true, 512, \JSON_THROW_ON_ERROR);

        return new PartieBruteDTO(Colonne::texte($ligne['id']), Colonne::texte($ligne['jeu']), Colonne::entier($ligne['derniere_seq']), true === $ligne['terminee'], $etat);
    }

    public function evenementsVisibles(string $partieId, string $membreId, int $apres, int $jusqua): array
    {
        $evenements = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT seq, type, donnees FROM evenement_partie
             WHERE partie_id = :partie AND seq > :apres AND seq <= :jusqua AND (destinataire IS NULL OR destinataire = :membre)
             ORDER BY seq, rang',
            ['partie' => $partieId, 'apres' => $apres, 'jusqua' => $jusqua, 'membre' => $membreId],
        ) as $ligne) {
            /** @var array<string, mixed> $donnees */
            $donnees = json_decode(Colonne::texte($ligne['donnees']), true, 512, \JSON_THROW_ON_ERROR);
            $evenements[] = new EvenementPartieDTO(Colonne::entier($ligne['seq']), Colonne::texte($ligne['type']), $donnees);
        }

        return $evenements;
    }

    public function echues(\DateTimeImmutable $maintenant, int $limite): array
    {
        $parties = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT id, derniere_seq FROM partie WHERE terminee = false AND echeance_le IS NOT NULL AND echeance_le <= :maintenant ORDER BY echeance_le LIMIT :limite',
            ['maintenant' => InstantSql::versSql($maintenant), 'limite' => $limite],
            ['limite' => ParameterType::INTEGER],
        ) as $ligne) {
            $parties[] = new PartieEchueDTO(Colonne::texte($ligne['id']), Colonne::entier($ligne['derniere_seq']));
        }

        return $parties;
    }
}
