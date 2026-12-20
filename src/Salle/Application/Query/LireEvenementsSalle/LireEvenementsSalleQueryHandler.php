<?php

declare(strict_types=1);

namespace App\Salle\Application\Query\LireEvenementsSalle;

use App\Salle\Application\Loader\JournalSalleLoader;
use App\Salle\Domain\Exception\SalleException;
use App\Shared\Domain\Interface\Clock;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'query.bus')]
final readonly class LireEvenementsSalleQueryHandler
{
    public function __construct(private JournalSalleLoader $journal, private Clock $horloge)
    {
    }

    public function __invoke(LireEvenementsSalleQuery $requete): EvenementsSalleDTO
    {
        $depuis = max(0, $requete->depuisSeq);
        $journal = $this->journal->lire($requete->code, $requete->joueurId, $depuis, $this->horloge->maintenant()) ?? throw SalleException::introuvable();
        if (!$journal->demandeurEstMembre) {
            throw SalleException::pasDansLaSalle();
        }

        // A jour : rien a envoyer. En avance sur la salle : le journal n'est pas le sien (salle refaite), instantane.
        if ($depuis === $journal->seq) {
            return new EvenementsSalleDTO($journal->seq, false, []);
        }
        // Le premier evenement attendu est `depuis + 1` : s'il manque (purge au-dela de 500), le client a un trou.
        if ($depuis > $journal->seq || [] === $journal->evenements || $journal->evenements[0]->seq !== $depuis + 1) {
            return new EvenementsSalleDTO($journal->seq, true, []);
        }

        return new EvenementsSalleDTO($journal->seq, false, $journal->evenements);
    }
}
