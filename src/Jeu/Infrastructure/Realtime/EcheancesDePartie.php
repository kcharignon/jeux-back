<?php

declare(strict_types=1);

namespace App\Jeu\Infrastructure\Realtime;

use App\Jeu\Application\Command\AppliquerAction\AppliquerActionCommand;
use App\Jeu\Application\Query\ListerPartiesEchues\ListerPartiesEchuesQuery;
use App\Jeu\Application\Query\ListerPartiesEchues\PartiesEchuesDTO;
use App\Shared\Application\Bus\CommandBusInterface;
use App\Shared\Application\Bus\QueryBusInterface;
use App\Shared\Application\Realtime\TacheServeur;
use App\Shared\Domain\Exception\ExceptionMetier;
use App\Shared\Infrastructure\Realtime\Reessai;
use Psr\Log\LoggerInterface;
use Revolt\EventLoop;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Les chronometres d'une partie sont des echeances dans son etat (ADR 0012 point 5) : le serveur, jamais le client, dit que le
 * temps est ecoule. Plutot qu'une minuterie par echeance, a rearmer a chaque action et au demarrage, on demande 4 fois par
 * seconde a la base quelles parties ont depasse la leur (index partiel sur `echeance_le`) : un redemarrage, une notification
 * perdue ou une partie sans spectateur connecte ne changent rien, et la precision est de l'ordre de 250 ms.
 *
 * L'action `temps_ecoule` a pour cle `temps-{seq}` : rejouee, elle ne fait rien ; refusee par les regles (trop tot), elle est
 * retentee au tour suivant sans bruit (une seule ligne de journal par partie et par numero).
 */
#[AutoconfigureTag('app.realtime.tache')]
final class EcheancesDePartie implements TacheServeur
{
    private const SONDAGE_SECONDES = 0.25;

    private ?string $minuterie = null;
    /** @var array<string, int> les parties dont on a deja signale un refus, avec le numero concerne */
    private array $refusSignales = [];

    public function __construct(
        private readonly QueryBusInterface $requetes,
        private readonly CommandBusInterface $commandes,
        private readonly ResetInterface $resetter,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function demarrer(): void
    {
        $this->minuterie = EventLoop::repeat(self::SONDAGE_SECONDES, $this->sonderEnSecurite(...));
    }

    public function arreter(): void
    {
        if (null !== $this->minuterie) {
            EventLoop::cancel($this->minuterie);
            $this->minuterie = null;
        }
    }

    /** Une erreur ici ne doit jamais arreter le processus. */
    public function sonderEnSecurite(): void
    {
        try {
            $this->sonder();
        } catch (\Throwable $exception) {
            $this->logger->error('Echeances de parties en echec.', ['exception' => $exception::class, 'message' => $exception->getMessage()]);
        } finally {
            $this->resetter->reset();
        }
    }

    /** Emet `temps_ecoule` pour chaque partie dont l'echeance est passee. */
    public function sonder(): void
    {
        $echues = Reessai::uneFoisSiBaseCoupee(fn () => $this->requetes->ask(new ListerPartiesEchuesQuery()));
        \assert($echues instanceof PartiesEchuesDTO);

        $presentes = [];
        foreach ($echues->parties as $partie) {
            $presentes[$partie->partieId] = $partie->seq;
            try {
                $this->commandes->dispatch(new AppliquerActionCommand($partie->partieId, 'temps-'.$partie->seq, 'temps_ecoule', null));
                unset($this->refusSignales[$partie->partieId]);
            } catch (ExceptionMetier $refus) {
                if (($this->refusSignales[$partie->partieId] ?? null) !== $partie->seq) {
                    $this->refusSignales[$partie->partieId] = $partie->seq;
                    $this->logger->warning('Temps ecoule refuse par les regles.', ['code' => $refus->codeErreur(), 'seq' => $partie->seq]);
                }
            } finally {
                $this->resetter->reset();
            }
        }
        // On n'oublie que les parties qui ne sont plus echues (sinon la memoire grossirait avec les parties).
        $this->refusSignales = array_intersect_key($this->refusSignales, $presentes);
    }
}
