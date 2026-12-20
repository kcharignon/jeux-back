<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Console;

use App\Shared\Infrastructure\Realtime\ServeurTempsReel;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Demarre le serveur WebSocket (second point d'entree de la meme application, ADR 0003). Processus long : il ne rend la main
 * qu'a l'arret (SIGTERM, SIGINT) ou quand sa memoire depasse le plafond (Docker le relance : `restart: unless-stopped`).
 */
#[AsCommand(name: 'app:realtime:run', description: 'Demarre le serveur WebSocket du temps reel')]
final class ServeurTempsReelCommand extends Command
{
    public function __construct(
        private readonly ServeurTempsReel $serveur,
        /** @var list<string> */
        #[Autowire('%app.realtime.origines%')] private readonly array $origines,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('hote', null, InputOption::VALUE_REQUIRED, "Adresse d'ecoute", '0.0.0.0')
            ->addOption('port', null, InputOption::VALUE_REQUIRED, "Port d'ecoute", '8001');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $port = filter_var($input->getOption('port'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 65535]]);
        $hote = $input->getOption('hote');
        if (false === $port || !is_string($hote)) {
            $output->writeln('Port ou adresse invalide.');

            return Command::INVALID;
        }

        $this->serveur->executer($hote, $port, $this->origines);

        return Command::SUCCESS;
    }
}
