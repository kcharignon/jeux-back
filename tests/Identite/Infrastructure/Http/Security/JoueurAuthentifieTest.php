<?php

declare(strict_types=1);

namespace App\Tests\Identite\Infrastructure\Http\Security;

use App\Identite\Infrastructure\Http\Security\JoueurAuthentifie;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class JoueurAuthentifieTest extends TestCase
{
    public function testLIdentifiantDeSecuriteNEstPasLUuidSecret(): void
    {
        // Given un joueur authentifie
        $id = ControlledUuidGenerator::identifiant(1);
        $joueur = new JoueurAuthentifie($id, 'Léa');

        // Then l'identifiant que Symfony met dans ses jetons et ses journaux est une empreinte, stable, qui ne contient pas l'uuid
        self::assertSame($id, $joueur->id());
        self::assertSame('Léa', $joueur->pseudo());
        self::assertSame(16, strlen($joueur->getUserIdentifier()));
        self::assertStringNotContainsString(substr($id, 0, 8), $joueur->getUserIdentifier());
        self::assertSame($joueur->getUserIdentifier(), (new JoueurAuthentifie($id, 'Autre'))->getUserIdentifier());
        self::assertNotSame($joueur->getUserIdentifier(), (new JoueurAuthentifie(ControlledUuidGenerator::identifiant(2), 'Léa'))->getUserIdentifier());
        self::assertSame(['ROLE_JOUEUR'], $joueur->getRoles());
    }
}
