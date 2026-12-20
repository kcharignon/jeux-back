<?php

declare(strict_types=1);

namespace App\Tests\Helper\Base;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Base des tests « de bout en bout » de l'API : la requete traverse le vrai noyau (routage, ecouteurs, securite,
 * bus, base). Peu nombreux (ADR 0008) : la logique se prouve plus bas. Chaque test tourne dans une transaction annulee
 * (DAMA), comme un test de persistance.
 */
abstract class ApiTestCase extends KernelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
    }

    /**
     * @param array<string, mixed>|null $corps    JSON envoye (null = pas de corps)
     * @param array<string, string>     $entetes  par exemple ['Authorization' => 'Bearer ...']
     */
    protected function appeler(string $methode, string $adresse, ?array $corps = null, array $entetes = []): Response
    {
        $requete = Request::create($adresse, $methode, [], [], [], [], null === $corps ? null : json_encode($corps, JSON_THROW_ON_ERROR));
        if (null !== $corps) {
            $requete->headers->set('Content-Type', 'application/json');
        }
        foreach ($entetes as $nom => $valeur) {
            $requete->headers->set($nom, $valeur);
        }

        return self::$kernel?->handle($requete) ?? throw new \LogicException('Noyau non demarre.');
    }

    /** Comme `appeler`, avec un corps texte envoye tel quel (JSON illisible, par exemple). */
    protected function appelerBrut(string $methode, string $adresse, string $corps): Response
    {
        $requete = Request::create($adresse, $methode, [], [], [], [], $corps);
        $requete->headers->set('Content-Type', 'application/json');

        return self::$kernel?->handle($requete) ?? throw new \LogicException('Noyau non demarre.');
    }

    /** @return array<string, mixed> */
    protected function json(Response $reponse): array
    {
        $decode = json_decode((string) $reponse->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($decode);

        /** @var array<string, mixed> $decode */
        return $decode;
    }
}
