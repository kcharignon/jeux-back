<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Http\Api\Health;

use App\Tests\Helper\Base\ApiTestCase;

/** Bout en bout : la requete traverse le vrai noyau (routage, ecouteurs). */
final class HealthApiControllerTest extends ApiTestCase
{
    public function testLaSanteRepond204SansCorpsNiAuthentification(): void
    {
        // When on interroge la sante sans rien envoyer
        $reponse = $this->appeler('GET', '/api/v1/health');

        // Then 204, aucun corps, et pas de no-store (le controle de deploiement n'en a pas besoin)
        self::assertSame(204, $reponse->getStatusCode());
        self::assertSame('', $reponse->getContent());
        self::assertStringNotContainsString('no-store', (string) $reponse->headers->get('Cache-Control'));
    }

    public function testUneRouteInconnueRepondDansLeFormatDesErreursEtSansCache(): void
    {
        // When on appelle une route qui n'existe pas (le routeur repond avant la securite : les routes sont publiques, dans le contrat)
        $reponse = $this->appeler('GET', '/api/v1/inconnu');

        // Then 404 au format {error:{message}} avec un code stable, jamais la page d'erreur du noyau, et sans cache
        self::assertSame(404, $reponse->getStatusCode());
        self::assertSame(['error' => ['message' => 'REQUETE_INVALIDE']], $this->json($reponse));
        self::assertStringContainsString('no-store', (string) $reponse->headers->get('Cache-Control'));
    }

    public function testUneMauvaiseMethodeRepond405DansLeFormatDesErreurs(): void
    {
        // When on poste sur une route qui n'accepte que GET
        $reponse = $this->appeler('POST', '/api/v1/health');

        // Then 405 au format des erreurs
        self::assertSame(405, $reponse->getStatusCode());
        self::assertSame(['error' => ['message' => 'REQUETE_INVALIDE']], $this->json($reponse));
    }
}
