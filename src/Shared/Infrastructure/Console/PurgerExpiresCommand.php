<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Console;

use App\Shared\Application\Purge\PurgeurExpires;
use App\Shared\Domain\Interface\Clock;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Supprime salles et joueurs expires (ADR 0007 : tout est temporaire). Sa planification est JB-012. */
#[AsCommand(name: 'app:purger-expires', description: 'Supprime les salles et les joueurs expires')]
final class PurgerExpiresCommand extends Command
{
    /** @param iterable<PurgeurExpires> $purgeurs */
    public function __construct(
        #[AutowireIterator('app.purgeur')] private readonly iterable $purgeurs,
        private readonly Clock $horloge,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $maintenant = $this->horloge->maintenant();
        foreach ($this->purgeurs as $purgeur) {
            $output->writeln(sprintf('%d %s expire(s) supprime(s).', $purgeur->purger($maintenant), $purgeur->nom()));
        }

        return Command::SUCCESS;
    }
}
