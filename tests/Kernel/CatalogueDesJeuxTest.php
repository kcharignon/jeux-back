<?php

declare(strict_types=1);

namespace App\Tests\Kernel;

use App\Tests\Helper\Base\ApiTestCase;

/** Bout en bout : vrai noyau, vraie securite, vrais bus. Le catalogue de test contient le mini-jeu (le vrai jeu arrive avec JB-016) ; le parcours complet est dans `LancerPartieTest`. */
final class CatalogueDesJeuxTest extends ApiTestCase
{
    public function testLeCatalogueEstReserveAuxJoueursConnectesEtRendUneListe(): void
    {
        // When un inconnu demande le catalogue
        $refus = $this->appeler('GET', '/api/v1/jeux');

        // Then 401
        self::assertSame(401, $refus->getStatusCode());

        // When un joueur connecte le demande
        $creation = $this->appeler('POST', '/api/v1/joueurs', ['pseudo' => 'Alice']);
        self::assertSame(201, $creation->getStatusCode());
        $uuid = $this->json($creation)['id'];
        self::assertIsString($uuid);
        $reponse = $this->appeler('GET', '/api/v1/jeux', null, ['Authorization' => 'Bearer '.$uuid]);

        // Then 200 et une liste au format du contrat
        self::assertSame(200, $reponse->getStatusCode());
        $corps = $this->json($reponse);
        self::assertSame(['member', 'totalItems'], array_keys($corps));
        self::assertIsArray($corps['member']);
        self::assertSame(count($corps['member']), $corps['totalItems']);
    }
}
