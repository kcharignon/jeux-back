<?php

declare(strict_types=1);

namespace App\Jeu\Infrastructure\Console;

use App\Jeu\Domain\Jeux\DessineDesMots\ChoixDeMots;
use App\Jeu\Domain\Jeux\DessineDesMots\Dictionnaire;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reecrit le fichier de mots avec les poids COURANTS (poids du fichier + choix des dessinateurs), pour les versionner (ADR 0012
 * point 2). Meme ordre, meme forme (une entree par ligne). `--solder` remet ensuite les compteurs a zero : a n'utiliser que
 * si le fichier exporte est celui qui sera deploye, sinon les choix seraient comptes deux fois.
 */
#[AsCommand(name: 'app:mots:exporter', description: 'Reecrit le fichier de mots avec les poids courants (fichier + choix)')]
final class ExporterMotsCommand extends Command
{
    public function __construct(
        private readonly Dictionnaire $dictionnaire,
        private readonly ChoixDeMots $choix,
        #[Autowire('%kernel.project_dir%/data/dessine-des-mots/mots.json')] private readonly string $fichierParDefaut,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('fichier', null, InputOption::VALUE_REQUIRED, 'Le fichier a ecrire', $this->fichierParDefaut)
            ->addOption('solder', null, InputOption::VALUE_NONE, 'Remet les compteurs de choix a zero apres l\'ecriture (le fichier les contient desormais)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $fichier = $input->getOption('fichier');
        if (!is_string($fichier) || '' === $fichier) {
            $output->writeln('Fichier de destination invalide.');

            return Command::INVALID;
        }

        $poids = $this->dictionnaire->poids();
        $lignes = [];
        foreach ($this->dictionnaire->poidsDeDepart() as $mot => $_) {
            $lignes[] = json_encode(['mot' => $mot, 'poids' => $poids[$mot] ?? 1], \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
        }

        // Ecrit puis renomme : un fichier jamais a moitie ecrit.
        $temporaire = $fichier.'.tmp';
        file_put_contents($temporaire, "[\n".implode(",\n", $lignes)."\n]\n");
        rename($temporaire, $fichier);
        $output->writeln(sprintf('%d mots ecrits dans %s.', count($lignes), $fichier));

        if (true === $input->getOption('solder')) {
            $output->writeln(sprintf('%d compteur(s) remis a zero.', $this->choix->solder()));
        }

        return Command::SUCCESS;
    }
}
