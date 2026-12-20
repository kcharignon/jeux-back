<?php

declare(strict_types=1);

namespace App\Tests\Kernel;

use App\Jeu\Application\Command\AppliquerAction\AppliquerActionCommand;
use App\Shared\Infrastructure\Bus\MessengerCommandBus;
use App\Tests\Helper\Base\ApiTestCase;
use App\Tests\Helper\Clock\FrozenClock;
use Doctrine\DBAL\Connection;

/**
 * Bout en bout (JB-017) : le choix volontaire d'un mot fait peser le mot un peu plus lourd ; le mot pris d'office ne compte pas.
 * Les ecouteurs de jeu sont branches par l'etiquette du conteneur, dans la transaction de l'action.
 */
final class ChoixDeMotTest extends ApiTestCase
{
    public function testSeulUnChoixVolontaireCompteEtUneActionRejoueeNeCompteQuUneFois(): void
    {
        // Given une partie de « Dessine des mots » a deux : le premier dessinateur a trois mots a choisir
        [$partieId, $dessinateur, $propositions] = $this->lancerUnePartie();
        $commandes = self::getContainer()->get(MessengerCommandBus::class);
        self::assertInstanceOf(MessengerCommandBus::class, $commandes);

        // When il choisit le deuxieme, et que son action est rejouee (reseau capricieux)
        $commandes->dispatch(new AppliquerActionCommand($partieId, 'choix-1', 'choisir_mot', $dessinateur, ['mot' => $propositions[1]]));
        $commandes->dispatch(new AppliquerActionCommand($partieId, 'choix-1', 'choisir_mot', $dessinateur, ['mot' => $propositions[1]]));

        // Then ce mot, et lui seul, a ete choisi une fois
        self::assertSame([$propositions[1] => 1], $this->choix());

        // When la manche suivante, personne ne choisit : le premier mot est pris d'office apres 15 s
        $horloge = self::getContainer()->get(FrozenClock::class);
        self::assertInstanceOf(FrozenClock::class, $horloge);
        $horloge->avancerDe('30 seconds');
        $commandes->dispatch(new AppliquerActionCommand($partieId, 'temps-1', 'temps_ecoule', null));
        $horloge->avancerDe('6 seconds');
        $commandes->dispatch(new AppliquerActionCommand($partieId, 'temps-2', 'temps_ecoule', null));
        $horloge->avancerDe('16 seconds');
        $commandes->dispatch(new AppliquerActionCommand($partieId, 'temps-3', 'temps_ecoule', null));

        // Then le mot pris d'office n'a rien ajoute
        self::assertSame([$propositions[1] => 1], $this->choix());
    }

    /** @return array{string, string, list<string>} l'identifiant de la partie, le dessinateur (identifiant public), ses trois mots */
    private function lancerUnePartie(): array
    {
        $alice = $this->creerJoueur('Alice');
        $bruno = $this->creerJoueur('Bruno');
        $salle = $this->json($this->appeler('POST', '/api/v1/salles', null, ['Authorization' => 'Bearer '.$alice]));
        $code = $salle['code'];
        self::assertIsString($code);
        $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, ['Authorization' => 'Bearer '.$bruno]);
        $partie = $this->json($this->appeler('POST', '/api/v1/salles/'.$code.'/parties', ['jeu' => 'dessine-des-mots'], ['Authorization' => 'Bearer '.$alice]))['partie'];
        self::assertIsArray($partie);
        $partieId = $partie['id'];
        self::assertIsString($partieId);

        $etat = $this->connexion()->fetchOne('SELECT etat::text FROM partie WHERE id = :id', ['id' => $partieId]);
        self::assertIsString($etat);
        $etat = json_decode($etat, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($etat);
        $dessinateur = $etat['dessinateur'];
        self::assertIsString($dessinateur);
        $propositions = array_values(array_filter((array) $etat['propositions'], 'is_string'));
        self::assertCount(3, $propositions);

        return [$partieId, $dessinateur, $propositions];
    }

    /** @return array<string, int> */
    private function choix(): array
    {
        $choix = [];
        foreach ($this->connexion()->fetchAllAssociative('SELECT mot, nombre FROM mot_choix') as $ligne) {
            self::assertIsString($ligne['mot']);
            self::assertIsInt($ligne['nombre']);
            $choix[$ligne['mot']] = $ligne['nombre'];
        }

        return $choix;
    }

    private function connexion(): Connection
    {
        /** @var Connection $connexion */
        $connexion = self::getContainer()->get('doctrine.dbal.default_connection');

        return $connexion;
    }

    private function creerJoueur(string $pseudo): string
    {
        $reponse = $this->appeler('POST', '/api/v1/joueurs', ['pseudo' => $pseudo]);
        self::assertSame(201, $reponse->getStatusCode());
        $id = $this->json($reponse)['id'];
        self::assertIsString($id);

        return $id;
    }
}
