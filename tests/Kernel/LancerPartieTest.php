<?php

declare(strict_types=1);

namespace App\Tests\Kernel;

use App\Tests\Helper\Base\ApiTestCase;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bout en bout (JB-008) : vrai noyau, vraie securite, vrais bus (dont la transaction qui lie la salle et la partie), vraie base.
 * Le catalogue de test contient le mini-jeu « comptage » (config/services.yaml, `when@test`).
 */
final class LancerPartieTest extends ApiTestCase
{
    public function testLHoteLanceUnePartieEtTouteLaSalleLaVoit(): void
    {
        // Given Alice (hote) et Bruno dans une salle
        $alice = $this->creerJoueur('Alice');
        $bruno = $this->creerJoueur('Bruno');
        $code = $this->creerSalle($alice);
        $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, $this->bearer($bruno));

        // Then le catalogue annonce les jeux (le vrai et celui des tests) et leurs bornes, par identifiant
        $catalogue = $this->json($this->appeler('GET', '/api/v1/jeux', null, $this->bearer($alice)));
        self::assertSame([
            ['id' => 'dessine-des-mots', 'nom' => 'Dessine des mots', 'joueursMin' => 2, 'joueursMax' => 8],
            ['id' => 'comptage', 'nom' => 'Comptage', 'joueursMin' => 2, 'joueursMax' => 4],
        ], $catalogue['member']);

        // When Bruno (pas hote) essaie, ou qu'on demande un jeu inconnu
        $refusBruno = $this->appeler('POST', '/api/v1/salles/'.$code.'/parties', ['jeu' => 'comptage'], $this->bearer($bruno));
        $inconnu = $this->appeler('POST', '/api/v1/salles/'.$code.'/parties', ['jeu' => 'poker'], $this->bearer($alice));
        $vide = $this->appeler('POST', '/api/v1/salles/'.$code.'/parties', [], $this->bearer($alice));

        // Then 403 PAS_HOTE, 404 JEU_INCONNU, 400 REQUETE_INVALIDE (jeu absent) ; aucune partie
        self::assertSame([403, 'PAS_HOTE'], [$refusBruno->getStatusCode(), $this->message($refusBruno)]);
        self::assertSame([404, 'JEU_INCONNU'], [$inconnu->getStatusCode(), $this->message($inconnu)]);
        self::assertSame(400, $vide->getStatusCode());
        self::assertNull($this->json($this->appeler('GET', '/api/v1/salles/'.$code, null, $this->bearer($alice)))['partie']);
        self::assertSame(0, $this->compterParties());

        // When Alice lance « comptage »
        $lancement = $this->appeler('POST', '/api/v1/salles/'.$code.'/parties', ['jeu' => 'comptage'], $this->bearer($alice));

        // Then 201, Location, et la salle porte la partie (jeu + identifiant)
        self::assertSame(Response::HTTP_CREATED, $lancement->getStatusCode());
        self::assertSame('/api/v1/salles/'.$code, $lancement->headers->get('Location'));
        $salle = $this->json($lancement);
        $partie = $salle['partie'];
        self::assertIsArray($partie);
        self::assertSame('comptage', $partie['jeu']);
        self::assertIsString($partie['id']);
        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $partie['id']);

        // Et la partie existe en base avec les deux membres (identifiants publics, dans l'ordre) et un journal qui commence
        $ligne = $this->connexion()->fetchAssociative('SELECT jeu, joueurs, derniere_seq FROM partie WHERE id = :id', ['id' => $partie['id']]);
        self::assertIsArray($ligne);
        self::assertSame('comptage', $ligne['jeu']);
        self::assertIsString($ligne['joueurs']);
        self::assertSame(array_column($this->liste($salle), 'id'), json_decode($ligne['joueurs'], true, flags: JSON_THROW_ON_ERROR));
        self::assertSame(0, $ligne['derniere_seq']);

        // Et Bruno, qui rafraichit, voit la meme partie, par la salle comme par /moi
        $brunoVoit = $this->json($this->appeler('GET', '/api/v1/salles/'.$code, null, $this->bearer($bruno)));
        self::assertSame($partie, $brunoVoit['partie']);
        $moi = $this->json($this->appeler('GET', '/api/v1/moi', null, $this->bearer($bruno)));
        self::assertIsArray($moi['salleCourante']);
        self::assertSame($partie, $moi['salleCourante']['partie']);

        // Et le journal de la salle annonce le lancement, sans uuid de joueur
        $evenement = $this->connexion()->fetchAssociative("SELECT donnees::text AS donnees FROM evenement_salle WHERE type = 'partie.lancee'");
        self::assertIsArray($evenement);
        self::assertIsString($evenement['donnees']);
        self::assertSame(['jeu' => 'comptage', 'partieId' => $partie['id']], json_decode($evenement['donnees'], true, flags: JSON_THROW_ON_ERROR));

        // When Alice en lance une seconde
        $seconde = $this->appeler('POST', '/api/v1/salles/'.$code.'/parties', ['jeu' => 'comptage'], $this->bearer($alice));

        // Then 409 PARTIE_EN_COURS, rien de plus en base
        self::assertSame([409, 'PARTIE_EN_COURS'], [$seconde->getStatusCode(), $this->message($seconde)]);
        self::assertSame(1, $this->compterParties());
    }

    public function testSeuleDansSaSalleLHoteNeLancePasEtLaSalleNeChangePas(): void
    {
        // Given Alice seule (le jeu veut au moins deux joueurs)
        $alice = $this->creerJoueur('Alice');
        $code = $this->creerSalle($alice);

        // When elle lance
        $reponse = $this->appeler('POST', '/api/v1/salles/'.$code.'/parties', ['jeu' => 'comptage'], $this->bearer($alice));

        // Then 422 NOMBRE_DE_JOUEURS_INVALIDE, et la transaction a tout annule : pas de partie, ni dans la salle ni en base
        self::assertSame([422, 'NOMBRE_DE_JOUEURS_INVALIDE'], [$reponse->getStatusCode(), $this->message($reponse)]);
        self::assertNull($this->json($this->appeler('GET', '/api/v1/salles/'.$code, null, $this->bearer($alice)))['partie']);
        self::assertSame(0, $this->compterParties());
    }

    public function testSansJetonOuSurUneSalleInconnueOnNeLancePas(): void
    {
        $alice = $this->creerJoueur('Alice');

        self::assertSame(401, $this->appeler('POST', '/api/v1/salles/K7M2QX/parties', ['jeu' => 'comptage'])->getStatusCode());
        $inconnue = $this->appeler('POST', '/api/v1/salles/ZZZZZZ/parties', ['jeu' => 'comptage'], $this->bearer($alice));
        self::assertSame([404, 'SALLE_INTROUVABLE'], [$inconnue->getStatusCode(), $this->message($inconnue)]);
    }

    private function compterParties(): int
    {
        $total = $this->connexion()->fetchOne('SELECT count(*) FROM partie');
        self::assertIsInt($total);

        return $total;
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

    private function message(Response $reponse): string
    {
        $erreur = $this->json($reponse)['error'] ?? null;
        self::assertIsArray($erreur);
        self::assertIsString($erreur['message']);

        return $erreur['message'];
    }

    /**
     * @param array<string, mixed> $salle
     *
     * @return list<array<mixed>>
     */
    private function liste(array $salle): array
    {
        $joueurs = $salle['joueurs'];
        self::assertIsArray($joueurs);

        $liste = [];
        foreach ($joueurs as $joueur) {
            self::assertIsArray($joueur);
            $liste[] = $joueur;
        }

        return $liste;
    }
}
