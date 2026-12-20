<?php

declare(strict_types=1);

namespace App\Salle\Infrastructure\Realtime;

use App\Salle\Application\Query\LireEvenementsSalle\EvenementsSalleDTO;
use App\Salle\Application\Query\LireEvenementsSalle\LireEvenementsSalleQuery;
use App\Salle\Application\Query\LireSalle\LireSalleQuery;
use App\Salle\Application\Query\LireSalle\SalleDTO;
use App\Shared\Application\Bus\QueryBusInterface;
use App\Shared\Application\Realtime\Connexion;
use App\Shared\Application\Realtime\Message;
use App\Shared\Application\Realtime\MessageHandler;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * `room.join` et `room.leave` (docs/realtime/protocole.md, regles 2 a 5). Une traduction : le message devient des requetes
 * sur le bus (jamais un repository), la reponse est calculee POUR CE joueur (`estMoi`), et le serveur n'envoie jamais
 * l'uuid d'un joueur. Le suivi (qui recoit quoi) est dans `SuiviDesSalles`, la diffusion dans `DiffuseurDeSalle`.
 */
#[AutoconfigureTag('app.realtime.handler')]
final readonly class SalleMessageHandler implements MessageHandler
{
    public function __construct(private QueryBusInterface $requetes, private SuiviDesSalles $suivi, private EmetteurDeSalle $emetteur)
    {
    }

    public function types(): array
    {
        return ['room.join', 'room.leave'];
    }

    public function traiter(Connexion $connexion, Message $message): void
    {
        $code = $message->payload['code'];
        $id = $message->id;
        \assert(is_string($code) && is_string($id)); // garanti par le schema (`room.join` et `room.leave` exigent `code` et `id`)

        if ('room.leave' === $message->type) {
            $this->quitter($connexion, $code, $id);

            return;
        }
        $seq = $message->payload['seq'] ?? null;
        $this->rejoindre($connexion, $code, $id, is_int($seq) ? $seq : null);
    }

    public function surFermeture(Connexion $connexion): void
    {
        foreach ($this->suivi->arreterToutes($connexion->id()) as $code) {
            $this->emetteur->annoncerPresence($code);
        }
    }

    private function rejoindre(Connexion $connexion, string $code, string $id, ?int $seqClient): void
    {
        // Refuse (`SALLE_INTROUVABLE`, `PAS_DANS_LA_SALLE`) avant tout effet : on ne suit que les salles dont on est membre.
        $salle = $this->requetes->ask(new LireSalleQuery($code, $connexion->joueurId()));
        \assert($salle instanceof SalleDTO);

        // Reprise sans trou : si le client donne son dernier `seq` et que le journal le couvre, on rejoue ce qui manque ; sinon l'etat entier.
        $rattrapage = null === $seqClient ? null : $this->requetes->ask(new LireEvenementsSalleQuery($salle->code, $seqClient));
        \assert(null === $rattrapage || $rattrapage instanceof EvenementsSalleDTO);
        $evenements = null !== $rattrapage && !$rattrapage->instantaneRequis ? $rattrapage : null;
        $seqAtteint = null === $evenements ? $salle->seq : $evenements->seq;

        $this->suivi->arreter($salle->code, $connexion->id()); // un `room.join` repete remplace le precedent
        $this->suivi->suivre($salle->code, $connexion, $this->membreId($salle), $seqAtteint);

        if (null !== $evenements) {
            foreach ($evenements->evenements as $evenement) {
                $connexion->envoyer($this->emetteur->evenement($salle->code, $evenement));
            }
        } else {
            $connexion->envoyer($this->emetteur->snapshot($salle, $this->suivi->presents($salle->code)));
        }
        $connexion->envoyer($this->emetteur->accuse($id, $seqAtteint));
        $this->emetteur->annoncerPresence($salle->code);
    }

    private function quitter(Connexion $connexion, string $code, string $id): void
    {
        $suivait = $this->suivi->arreter($code, $connexion->id());
        $connexion->envoyer($this->emetteur->accuse($id));
        if ($suivait) {
            $this->emetteur->annoncerPresence($code);
        }
    }

    private function membreId(SalleDTO $salle): string
    {
        foreach ($salle->joueurs as $joueur) {
            if ($joueur->estMoi) {
                return $joueur->id;
            }
        }
        throw new \LogicException('Une salle lue par un membre le contient.'); // LireSalleQuery refuse un non-membre
    }
}
