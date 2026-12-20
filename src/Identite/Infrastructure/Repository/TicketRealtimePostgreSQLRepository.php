<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Repository;

use App\Identite\Domain\Interface\TicketRealtimeRepository;
use App\Identite\Domain\Model\JoueurId;
use App\Identite\Domain\Model\TicketRealtime;
use App\Shared\Infrastructure\Persistance\Colonne;
use App\Shared\Infrastructure\Persistance\InstantSql;
use Doctrine\DBAL\Connection;

/** Un ticket = une ligne `(empreinte, joueur, expiration)`. La consommation est un seul `DELETE ... RETURNING` : atomique, donc a usage unique. */
final readonly class TicketRealtimePostgreSQLRepository implements TicketRealtimeRepository
{
    public function __construct(private Connection $connexion)
    {
    }

    public function enregistrer(TicketRealtime $ticket): void
    {
        $this->connexion->executeStatement(
            'INSERT INTO ticket_realtime (empreinte, joueur_id, expire_le) VALUES (:empreinte, :joueur, :expire_le)',
            ['empreinte' => $ticket->empreinte(), 'joueur' => $ticket->joueurId()->valeur(), 'expire_le' => InstantSql::versSql($ticket->expireLe())],
        );
    }

    public function consommer(string $empreinte, \DateTimeImmutable $maintenant): ?JoueurId
    {
        $ligne = $this->connexion->fetchAssociative(
            'DELETE FROM ticket_realtime WHERE empreinte = :empreinte RETURNING joueur_id, expire_le',
            ['empreinte' => $empreinte],
        );
        if (false === $ligne || InstantSql::depuisSql(Colonne::texte($ligne['expire_le'])) <= $maintenant) {
            return null;
        }

        return JoueurId::depuis(Colonne::texte($ligne['joueur_id']));
    }
}
