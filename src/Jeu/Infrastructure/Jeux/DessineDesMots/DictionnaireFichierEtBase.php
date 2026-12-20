<?php

declare(strict_types=1);

namespace App\Jeu\Infrastructure\Jeux\DessineDesMots;

use App\Jeu\Domain\Jeux\DessineDesMots\Dictionnaire;
use App\Shared\Infrastructure\Persistance\Colonne;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le fichier `data/dessine-des-mots/mots.json` (poids de depart, dans l'image : lecture seule en production) lu UNE fois par
 * processus, plus la table `mot_choix` (les choix des dessinateurs) lue a chaque tirage : poids effectif = poids du fichier
 * + nombre de choix. La table ne contient que les mots deja choisis : elle reste petite.
 */
final class DictionnaireFichierEtBase implements Dictionnaire
{
    /** @var array<string, int>|null mot => poids du fichier */
    private ?array $depart = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%/data/dessine-des-mots/mots.json')] private readonly string $fichier,
        private readonly Connection $connexion,
    ) {
    }

    public function poids(): array
    {
        $poids = $this->poidsDeDepart();
        foreach ($this->connexion->fetchAllAssociative('SELECT mot, nombre FROM mot_choix') as $choix) {
            $mot = Colonne::texte($choix['mot']);
            if (isset($poids[$mot])) {
                $poids[$mot] += Colonne::entier($choix['nombre']);
            }
        }

        return $poids;
    }

    public function connait(string $mot): bool
    {
        return isset($this->poidsDeDepart()[$mot]);
    }

    public function poidsDeDepart(): array
    {
        if (null !== $this->depart) {
            return $this->depart;
        }

        $mots = json_decode((string) file_get_contents($this->fichier), true, 8, \JSON_THROW_ON_ERROR);
        $depart = [];
        foreach (is_array($mots) ? $mots : [] as $entree) {
            if (is_array($entree) && is_string($entree['mot'] ?? null) && is_int($entree['poids'] ?? null)) {
                $depart[$entree['mot']] = $entree['poids'];
            }
        }

        return $this->depart = $depart;
    }
}
