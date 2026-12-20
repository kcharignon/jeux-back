<?php

declare(strict_types=1);

namespace App\Tests\Kernel;

use App\Tests\Helper\Base\ApiTestCase;
use Doctrine\DBAL\Connection;

/**
 * Bout en bout (JB-017) : un membre quitte la salle PENDANT une partie. Le jeu l'apprend dans la meme transaction ; quand il
 * ne reste pas assez de joueurs, la partie se termine et la salle est libre d'en lancer une autre.
 */
final class DepartPendantUnePartieTest extends ApiTestCase
{
    public function testQuandUnJoueurPartLaPartieContinueTantQuIlEnResteDeuxPuisLaSalleEstLibre(): void
    {
        // Given Alice (hote), Bruno et Chloe dans une salle ; Alice lance « Dessine des mots »
        $alice = $this->creerJoueur('Alice');
        $bruno = $this->creerJoueur('Bruno');
        $chloe = $this->creerJoueur('Chloe');
        $code = $this->creerSalle($alice);
        $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, $this->bearer($bruno));
        $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, $this->bearer($chloe));
        $lancement = $this->json($this->appeler('POST', '/api/v1/salles/'.$code.'/parties', ['jeu' => 'dessine-des-mots'], $this->bearer($alice)));
        $partie = $lancement['partie'];
        self::assertIsArray($partie);
        $partieId = $partie['id'];
        self::assertIsString($partieId);

        // When Chloe quitte la salle
        self::assertSame(204, $this->appeler('POST', '/api/v1/salles/'.$code.'/quitter', null, $this->bearer($chloe))->getStatusCode());

        // Then la partie continue avec deux joueurs, et la salle la porte toujours
        self::assertSame(2, $this->nombreDeJoueursActifs($partieId));
        self::assertSame($partie, $this->json($this->appeler('GET', '/api/v1/salles/'.$code, null, $this->bearer($alice)))['partie']);

        // When Bruno quitte aussi : il ne reste qu'Alice
        $this->appeler('POST', '/api/v1/salles/'.$code.'/quitter', null, $this->bearer($bruno));

        // Then la partie est terminee, la salle est libre, et son journal l'annonce
        self::assertTrue($this->estTerminee($partieId));
        self::assertNull($this->json($this->appeler('GET', '/api/v1/salles/'.$code, null, $this->bearer($alice)))['partie']);
        $types = $this->connexion()->fetchFirstColumn("SELECT type FROM evenement_salle WHERE donnees->>'partieId' = :id ORDER BY seq", ['id' => $partieId]);
        self::assertSame(['partie.lancee', 'partie.terminee'], $types);

        // Et Alice peut relancer une partie (avec un autre joueur arrive entre-temps)
        $dora = $this->creerJoueur('Dora');
        $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, $this->bearer($dora));
        $relance = $this->appeler('POST', '/api/v1/salles/'.$code.'/parties', ['jeu' => 'dessine-des-mots'], $this->bearer($alice));
        self::assertSame(201, $relance->getStatusCode());
    }

    public function testQuitterUneSalleSansPartieOuUnSpectateurNeChangeRien(): void
    {
        // Given deux joueurs en partie, et Chloe arrivee apres le lancement (spectatrice)
        $alice = $this->creerJoueur('Alice');
        $bruno = $this->creerJoueur('Bruno');
        $chloe = $this->creerJoueur('Chloe');
        $code = $this->creerSalle($alice);
        $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, $this->bearer($bruno));
        $partie = $this->json($this->appeler('POST', '/api/v1/salles/'.$code.'/parties', ['jeu' => 'dessine-des-mots'], $this->bearer($alice)))['partie'];
        self::assertIsArray($partie);
        $partieId = $partie['id'];
        self::assertIsString($partieId);
        $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, $this->bearer($chloe));

        // When la spectatrice quitte
        $this->appeler('POST', '/api/v1/salles/'.$code.'/quitter', null, $this->bearer($chloe));

        // Then la partie n'a pas bouge
        self::assertSame(2, $this->nombreDeJoueursActifs($partieId));
        self::assertFalse($this->estTerminee($partieId));
    }

    private function nombreDeJoueursActifs(string $partieId): int
    {
        $etat = $this->connexion()->fetchOne('SELECT etat->\'joueurs\' FROM partie WHERE id = :id', ['id' => $partieId]);
        self::assertIsString($etat);
        $joueurs = json_decode($etat, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($joueurs);

        return count($joueurs);
    }

    private function estTerminee(string $partieId): bool
    {
        return true === $this->connexion()->fetchOne('SELECT terminee FROM partie WHERE id = :id', ['id' => $partieId]);
    }

    private function connexion(): Connection
    {
        /** @var Connection $connexion */
        $connexion = self::getContainer()->get('doctrine.dbal.default_connection');

        return $connexion;
    }

    private function creerSalle(string $joueur): string
    {
        $salle = $this->json($this->appeler('POST', '/api/v1/salles', null, $this->bearer($joueur)));
        self::assertIsString($salle['code']);

        return $salle['code'];
    }

    private function creerJoueur(string $pseudo): string
    {
        $reponse = $this->appeler('POST', '/api/v1/joueurs', ['pseudo' => $pseudo]);
        self::assertSame(201, $reponse->getStatusCode());
        $id = $this->json($reponse)['id'];
        self::assertIsString($id);

        return $id;
    }

    /** @return array<string, string> */
    private function bearer(string $uuid): array
    {
        return ['Authorization' => 'Bearer '.$uuid];
    }
}
