<?php

declare(strict_types=1);

namespace App\Jeu\Infrastructure\Realtime;

use App\Jeu\Application\Query\LirePartie\LirePartieQuery;
use App\Jeu\Application\Query\LirePartie\PartieDTO;
use App\Shared\Application\Bus\QueryBusInterface;
use App\Shared\Application\Realtime\TacheServeur;
use App\Shared\Domain\Exception\ExceptionMetier;
use App\Shared\Infrastructure\Realtime\NotificationsPostgreSQL;
use App\Shared\Infrastructure\Realtime\Reessai;
use Psr\Log\LoggerInterface;
use Revolt\EventLoop;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Porte les actions d'une partie (le journal) a ceux qui la suivent. Comme pour les salles (ADR 0011), le journal est la source :
 * `NOTIFY partie` reveille (la charge est l'identifiant de la partie), et une relecture de securite toutes les 5 secondes
 * rattrape une notification perdue. Chaque abonne a son propre `seq` : on ne lui envoie que ce qui suit.
 *
 * Ce que recoit un abonne apres une action : les evenements qu'il a le droit de voir et que le client veut tels quels
 * (`game.event`), puis, sauf pour un simple trait de dessin, sa vue entiere (`game.snapshot`) : la vue est la verite, les
 * evenements n'en sont que l'illustration.
 */
#[AutoconfigureTag('app.realtime.tache')]
final class DiffuseurDePartie implements TacheServeur
{
    public const CANAL = 'partie';
    private const SONDAGE_SECONDES = 0.1;
    private const SECURITE_SECONDES = 5.0;

    /** @var list<string> */
    private array $minuteries = [];
    private int $reconnexionsVues = 0;

    public function __construct(
        private readonly SuiviDesParties $suivi,
        private readonly EmetteurDePartie $emetteur,
        private readonly QueryBusInterface $requetes,
        private readonly NotificationsPostgreSQL $notifications,
        private readonly ResetInterface $resetter,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function demarrer(): void
    {
        $this->notifications->ecouter(self::CANAL);
        $this->reconnexionsVues = $this->notifications->reconnexions();
        $this->minuteries[] = EventLoop::repeat(self::SONDAGE_SECONDES, $this->sonderEnSecurite(...));
        $this->minuteries[] = EventLoop::repeat(self::SECURITE_SECONDES, $this->relireEnSecurite(...));
    }

    public function arreter(): void
    {
        foreach ($this->minuteries as $minuterie) {
            EventLoop::cancel($minuterie);
        }
        $this->minuteries = [];
    }

    /** Appelee toutes les 100 ms : une erreur ici ne doit jamais arreter le processus. */
    public function sonderEnSecurite(): void
    {
        $this->proteger($this->sonder(...));
    }

    /** Appelee toutes les 5 s : le filet de securite contre une notification perdue. */
    public function relireEnSecurite(): void
    {
        $this->proteger($this->relireToutes(...));
    }

    public function sonder(): void
    {
        $identifiants = $this->notifications->recuperer();
        if ($this->notifications->reconnexions() !== $this->reconnexionsVues) {
            $this->reconnexionsVues = $this->notifications->reconnexions();
            $this->relireToutes(); // une notification a pu se perdre pendant la coupure

            return;
        }
        foreach (array_unique($identifiants) as $partieId) {
            $this->diffuser($partieId);
        }
    }

    public function relireToutes(): void
    {
        foreach ($this->suivi->parties() as $partieId) {
            $this->diffuser($partieId);
        }
    }

    /** Envoie a chaque abonne de la partie ce qui suit son dernier `seq`. Sans abonne, ne lit rien. */
    public function diffuser(string $partieId): void
    {
        // Les abonnes qui en sont au meme point et qui sont le meme membre recoivent la meme chose : une lecture pour eux.
        $groupes = [];
        foreach ($this->suivi->abonnes($partieId) as $abonne) {
            $groupes[$abonne->membreId.'/'.$abonne->seq][] = $abonne;
        }

        foreach ($groupes as $abonnes) {
            $premier = $abonnes[0];
            try {
                $partie = Reessai::uneFoisSiBaseCoupee(fn () => $this->requetes->ask(new LirePartieQuery($partieId, $premier->membreId, $premier->seq, false)));
                \assert($partie instanceof PartieDTO);
                if ($partie->seq === $premier->seq) {
                    continue;
                }
                $evenements = $partie->evenements;
                $avecVue = [] !== array_filter($evenements, static fn ($e): bool => 'dessin.action' !== $e->type) || [] === $evenements;
                if ($avecVue) {
                    // La vue et sa position viennent d'une seule lecture : l'abonne repart de ce numero-la.
                    $partie = Reessai::uneFoisSiBaseCoupee(fn () => $this->requetes->ask(new LirePartieQuery($partieId, $premier->membreId, $premier->seq, true)));
                    \assert($partie instanceof PartieDTO);
                }
            } catch (ExceptionMetier) {
                $this->suivi->oublier($partieId); // la partie a disparu : plus rien a envoyer

                return;
            }

            $messages = [];
            foreach ($partie->evenements as $evenement) {
                if (in_array($evenement->type, EmetteurDePartie::EVENEMENTS_RELAYES, true)) {
                    $messages[] = $this->emetteur->evenement($partieId, $evenement);
                }
            }
            if ($avecVue) {
                $messages[] = $this->emetteur->snapshot($partie);
            }
            foreach ($abonnes as $abonne) {
                foreach ($messages as $message) {
                    $abonne->connexion->envoyer($message);
                }
                $abonne->seq = $partie->seq;
            }
        }
    }

    /** Une erreur ici ne doit jamais arreter le processus : on la journalise (sans donnee de joueur) et on reessaie au tour suivant. */
    private function proteger(\Closure $travail): void
    {
        try {
            $travail();
        } catch (\Throwable $exception) {
            $this->logger->error('Diffusion de partie en echec.', ['exception' => $exception::class, 'message' => $exception->getMessage()]);
        } finally {
            $this->resetter->reset();
        }
    }
}
