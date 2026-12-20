<?php

declare(strict_types=1);

namespace App\Jeu\Infrastructure\Realtime;

use App\Jeu\Application\Command\AppliquerAction\AppliquerActionCommand;
use App\Jeu\Application\Query\LireMembreDePartie\LireMembreDePartieQuery;
use App\Jeu\Application\Query\LireMembreDePartie\MembreDePartieDTO;
use App\Jeu\Application\Query\LirePartie\LirePartieQuery;
use App\Jeu\Application\Query\LirePartie\PartieDTO;
use App\Shared\Application\Bus\CommandBusInterface;
use App\Shared\Application\Bus\QueryBusInterface;
use App\Shared\Application\Realtime\Connexion;
use App\Shared\Application\Realtime\Message;
use App\Shared\Application\Realtime\MessageHandler;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * `game.join`, `game.leave` et `game.action` (docs/realtime/protocole.md). Une traduction : le message devient une requete ou
 * une commande sur les bus (jamais un repository), la vue est calculee POUR CE membre, et ni l'uuid d'un joueur ni le mot ne
 * sont dans une reponse. Le client propose une action ; les regles du jeu decident.
 */
#[AutoconfigureTag('app.realtime.handler')]
final readonly class JeuMessageHandler implements MessageHandler
{
    public function __construct(
        private QueryBusInterface $requetes,
        private CommandBusInterface $commandes,
        private SuiviDesParties $suivi,
        private EmetteurDePartie $emetteur,
    ) {
    }

    public function types(): array
    {
        return ['game.join', 'game.leave', 'game.action'];
    }

    public function traiter(Connexion $connexion, Message $message): void
    {
        $partieId = $message->payload['partieId'];
        $id = $message->id;
        \assert(is_string($partieId) && is_string($id)); // garanti par le schema (les trois exigent `partieId` et `id`)

        match ($message->type) {
            'game.leave' => $this->quitter($connexion, $partieId, $id),
            'game.action' => $this->agir($connexion, $partieId, $id, $message->payload),
            default => $this->rejoindre($connexion, $partieId, $id),
        };
    }

    public function surFermeture(Connexion $connexion): void
    {
        $this->suivi->arreterToutes($connexion->id());
    }

    /** Refuse (`PARTIE_INTROUVABLE`, en exception metier) la partie inconnue ou celle dont ce joueur n'est pas dans la salle. */
    private function rejoindre(Connexion $connexion, string $partieId, string $id): void
    {
        $membre = $this->requetes->ask(new LireMembreDePartieQuery($partieId, $connexion->joueurId()));
        \assert($membre instanceof MembreDePartieDTO);
        $partie = $this->requetes->ask(new LirePartieQuery($partieId, $membre->membreId));
        \assert($partie instanceof PartieDTO);

        // Un `game.join` repete remplace le precedent. L'instantane et le dessin viennent de la meme lecture : aucun trou apres eux.
        $this->suivi->arreter($partieId, $connexion->id());
        $this->suivi->suivre($partieId, $connexion, $membre->membreId, $partie->seq);

        $connexion->envoyer($this->emetteur->snapshot($partie));
        foreach ($this->emetteur->dessin($partie) as $morceau) {
            $connexion->envoyer($morceau);
        }
        $connexion->envoyer($this->emetteur->accuse($id, $partie->seq));
    }

    private function quitter(Connexion $connexion, string $partieId, string $id): void
    {
        $this->suivi->arreter($partieId, $connexion->id());
        $connexion->envoyer($this->emetteur->accuse($id));
    }

    /**
     * @param array<string, mixed> $payload
     *
     * Les refus du jeu (`ACTION_ILLEGALE`, `PAS_DEVINEUR`, `PARTIE_TERMINEE`) remontent en exception metier : le traiteur en fait un `error`.
     */
    private function agir(Connexion $connexion, string $partieId, string $id, array $payload): void
    {
        $abonne = $this->suivi->abonne($partieId, $connexion->id());
        if (null === $abonne) {
            // On n'agit que dans une partie qu'on suit (donc dont on est membre) : `game.join` d'abord.
            $connexion->envoyer(new Message('error', ['code' => 'PARTIE_INTROUVABLE'], $id));

            return;
        }
        $type = $payload['type'];
        $donnees = $payload['donnees'];
        \assert(is_string($type) && is_array($donnees)); // garanti par le schema

        /** @var array<string, mixed> $donnees un objet JSON : des cles texte */

        // L'identifiant du message sert de cle d'idempotence, par membre : deux joueurs peuvent choisir le meme `id` sans se confondre.
        $this->commandes->dispatch(new AppliquerActionCommand($partieId, $abonne->membreId.':'.$id, $type, $abonne->membreId, $donnees));
        $connexion->envoyer($this->emetteur->accuse($id));
    }
}
