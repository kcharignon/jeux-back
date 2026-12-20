<?php

declare(strict_types=1);

namespace App\Salle\Infrastructure\Realtime;

use App\Salle\Application\Query\LireEvenementsSalle\EvenementsSalleDTO;
use App\Salle\Application\Query\LireEvenementsSalle\LireEvenementsSalleQuery;
use App\Salle\Application\Query\LireSalle\LireSalleQuery;
use App\Salle\Application\Query\LireSalle\SalleDTO;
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
 * Porte les changements de salle du journal aux connexions qui la suivent (ADR 0011). Le journal est la source ; `NOTIFY`
 * ne fait que reveiller (le serveur ecoute `salle`, la charge est le code de la salle), et une relecture de securite toutes
 * les 5 secondes rattrape une notification perdue. Chaque abonne a son propre `seq` : on ne lui envoie que ce qui suit, donc
 * jamais de doublon ni de trou, meme s'il vient d'arriver ou s'il est en retard.
 */
#[AutoconfigureTag('app.realtime.tache')]
final class DiffuseurDeSalle implements TacheServeur
{
    public const CANAL = 'salle';
    private const SONDAGE_SECONDES = 0.1;
    private const SECURITE_SECONDES = 5.0;

    /** @var list<string> */
    private array $minuteries = [];
    private int $reconnexionsVues = 0;

    public function __construct(
        private readonly SuiviDesSalles $suivi,
        private readonly EmetteurDeSalle $emetteur,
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

    /** Lit les notifications arrivees : une salle suivie est relue, et si la ligne a ete refaite, toutes le sont. */
    public function sonder(): void
    {
        $codes = $this->notifications->recuperer();
        if ($this->notifications->reconnexions() !== $this->reconnexionsVues) {
            $this->reconnexionsVues = $this->notifications->reconnexions();
            $this->relireToutes(); // une notification a pu se perdre pendant la coupure

            return;
        }
        foreach (array_unique($codes) as $code) {
            $this->diffuser($code);
        }
    }

    public function relireToutes(): void
    {
        foreach ($this->suivi->codes() as $code) {
            $this->diffuser($code);
        }
    }

    /** Envoie a chaque abonne de la salle ce qui suit son dernier `seq`. Sans abonne, ne lit rien. */
    public function diffuser(string $code): void
    {
        $abonnes = $this->suivi->abonnes($code);
        if ([] === $abonnes) {
            return;
        }

        try {
            $journal = Reessai::uneFoisSiBaseCoupee(fn () => $this->requetes->ask(new LireEvenementsSalleQuery($code, min(array_map(static fn (Abonne $a): int => $a->seq, $abonnes)))));
            \assert($journal instanceof EvenementsSalleDTO);
        } catch (ExceptionMetier) {
            $this->suivi->oublier($code); // la salle a expire : plus rien a envoyer (`room.join` repondra SALLE_INTROUVABLE)

            return;
        }

        if ($journal->instantaneRequis) {
            $this->renvoyerLEtat($code, $journal->seq);

            return;
        }

        $partis = false;
        foreach ($journal->evenements as $evenement) {
            // Les abonnes sont relus a chaque evenement : un membre parti ne recoit rien de ce qui suit son depart.
            foreach ($this->suivi->abonnes($code) as $abonne) {
                if ($abonne->seq < $evenement->seq) {
                    $abonne->connexion->envoyer($this->emetteur->evenement($code, $evenement));
                    $abonne->seq = $evenement->seq;
                }
            }
            if ('membre.parti' === $evenement->type && is_string($evenement->donnees['membreId'] ?? null)) {
                $this->suivi->retirerMembre($code, $evenement->donnees['membreId']);
                $partis = true;
            }
        }
        if ($partis) {
            $this->emetteur->annoncerPresence($code);
        }
    }

    /** Un abonne en retard (evenements purges) ou en avance (salle refaite) : etat entier, calcule pour lui. */
    private function renvoyerLEtat(string $code, int $seqCourant): void
    {
        foreach ($this->suivi->abonnes($code) as $abonne) {
            if ($abonne->seq === $seqCourant) {
                continue;
            }
            try {
                $salle = $this->requetes->ask(new LireSalleQuery($code, $abonne->connexion->joueurId()));
                \assert($salle instanceof SalleDTO);
            } catch (ExceptionMetier) {
                $this->suivi->arreter($code, $abonne->connexion->id()); // plus membre : il ne suit plus
                continue;
            }
            $abonne->connexion->envoyer($this->emetteur->snapshot($salle, $this->suivi->presents($code)));
            $abonne->seq = $salle->seq;
        }
    }

    /** Une erreur ici ne doit jamais arreter le processus : on la journalise (sans donnee de joueur) et on reessaie au tour suivant. */
    private function proteger(\Closure $travail): void
    {
        try {
            $travail();
        } catch (\Throwable $exception) {
            $this->logger->error('Diffusion de salle en echec.', ['exception' => $exception::class, 'message' => $exception->getMessage()]);
        } finally {
            $this->resetter->reset();
        }
    }
}
