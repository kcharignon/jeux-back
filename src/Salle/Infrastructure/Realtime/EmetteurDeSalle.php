<?php

declare(strict_types=1);

namespace App\Salle\Infrastructure\Realtime;

use App\Salle\Application\Query\LireEvenementsSalle\EvenementSalleDTO;
use App\Salle\Application\Query\LireSalle\JoueurDansSalleDTO;
use App\Salle\Application\Query\LireSalle\SalleDTO;
use App\Shared\Application\Realtime\Message;

/** Fabrique les messages de salle du protocole (`room.*`) : la forme est celle des schemas de `docs/realtime/schemas/`. */
final readonly class EmetteurDeSalle
{
    public function __construct(private SuiviDesSalles $suivi)
    {
    }

    /** @param list<string> $presents */
    public function snapshot(SalleDTO $salle, array $presents): Message
    {
        return new Message('room.snapshot', [
            'salle' => [
                'code' => $salle->code,
                'capacite' => $salle->capacite,
                'expireLe' => $salle->expireLe,
                'seq' => $salle->seq,
                'joueurs' => array_map(static fn (JoueurDansSalleDTO $j): array => ['id' => $j->id, 'pseudo' => $j->pseudo, 'estHote' => $j->estHote, 'estMoi' => $j->estMoi], $salle->joueurs),
                'partie' => null === $salle->partie ? null : ['jeu' => $salle->partie->jeu, 'id' => $salle->partie->id],
            ],
            'presents' => $presents,
        ]);
    }

    public function evenement(string $code, EvenementSalleDTO $evenement): Message
    {
        return new Message('room.event', ['code' => $code, 'nom' => $evenement->type, 'donnees' => $evenement->donnees], null, $evenement->seq);
    }

    /** @param list<string> $presents */
    public function presence(string $code, array $presents): Message
    {
        return new Message('room.presence', ['code' => $code, 'presents' => $presents]);
    }

    /** `room.presence` a tous ceux qui suivent la salle (ils sont tous membres : la presence est une donnee de salle, pas privee). */
    public function annoncerPresence(string $code): void
    {
        $abonnes = $this->suivi->abonnes($code);
        if ([] === $abonnes) {
            return;
        }
        $message = $this->presence($code, $this->suivi->presents($code));
        foreach ($abonnes as $abonne) {
            $abonne->connexion->envoyer($message);
        }
    }

    public function accuse(string $id, ?int $seq = null): Message
    {
        return new Message('ack', null === $seq ? [] : ['seq' => $seq], $id);
    }
}
