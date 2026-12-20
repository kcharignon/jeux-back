<?php

declare(strict_types=1);

namespace App\Jeu\Infrastructure\Console;

use App\Jeu\Domain\Jeux\DessineDesMots\VerificateurDeMots;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Controle le fichier de mots (ADR 0012) : lance par la CI, un fichier faux ne passe pas. */
#[AsCommand(name: 'app:mots:verifier', description: 'Verifie le fichier de mots de « Dessine des mots » (nombre, alphabet, doublons, poids)')]
final class VerifierMotsCommand extends Command
{
    public const ATTENDU = 20_000;

    public function __construct(#[Autowire('%kernel.project_dir%/data/dessine-des-mots/mots.json')] private readonly string $fichierParDefaut)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('fichier', null, InputOption::VALUE_REQUIRED, 'Le fichier a verifier', $this->fichierParDefaut)
            ->addOption('attendu', null, InputOption::VALUE_REQUIRED, 'Le nombre de mots attendu', (string) self::ATTENDU);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $fichier = $input->getOption('fichier');
        $attendu = $input->getOption('attendu');
        if (!is_string($fichier) || !is_file($fichier) || !is_numeric($attendu)) {
            $output->writeln('Fichier introuvable ou nombre attendu invalide.');

            return Command::INVALID;
        }

        try {
            $mots = json_decode((string) file_get_contents($fichier), true, 8, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $output->writeln('Le fichier n\'est pas du JSON valide.');

            return Command::FAILURE;
        }

        $erreurs = VerificateurDeMots::verifier($mots, (int) $attendu);
        foreach ($erreurs as $erreur) {
            $output->writeln($erreur);
        }
        if ([] !== $erreurs) {
            return Command::FAILURE;
        }

        $output->writeln(sprintf('%d mots verifies : forme, alphabet, poids et doublons conformes.', (int) $attendu));

        return Command::SUCCESS;
    }
}
