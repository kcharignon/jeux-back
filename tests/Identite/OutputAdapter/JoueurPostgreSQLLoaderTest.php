<?php

declare(strict_types=1);

namespace App\Tests\Identite\OutputAdapter;

use App\Identite\Infrastructure\Loader\JoueurPostgreSQLLoader;
use App\Tests\Helper\Base\DatabaseTestCase;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;

final class JoueurPostgreSQLLoaderTest extends DatabaseTestCase
{
    public function testLitUnJoueurNonExpire(): void
    {
        // Given une ligne inseree par le test lui-meme
        $id = ControlledUuidGenerator::identifiant(1);
        $this->inserer($id, 'Léa', '2026-12-20 20:00:00.000000');

        // When on le lit a 13 h
        $dto = (new JoueurPostgreSQLLoader($this->connexion()))->lireActif($id, new \DateTimeImmutable('2026-12-20T13:00:00+00:00'));

        // Then le DTO porte l'identifiant, le pseudo et l'expiration (UTC)
        self::assertSame($id, $dto?->id);
        self::assertSame('Léa', $dto->pseudo);
        self::assertSame('2026-12-20T20:00:00+00:00', $dto->expireLe->format(\DATE_ATOM));
    }

    public function testUnExpireOuUnInconnuDonneNull(): void
    {
        // Given un joueur qui expire a 20 h
        $id = ControlledUuidGenerator::identifiant(1);
        $this->inserer($id, 'Léa', '2026-12-20 20:00:00.000000');
        $loader = new JoueurPostgreSQLLoader($this->connexion());

        // Then a 20 h pile (exclusif) et pour un inconnu : null, sans difference
        self::assertNull($loader->lireActif($id, new \DateTimeImmutable('2026-12-20T20:00:00+00:00')));
        self::assertNull($loader->lireActif(ControlledUuidGenerator::identifiant(99), new \DateTimeImmutable('2026-12-20T13:00:00+00:00')));
    }

    private function inserer(string $id, string $pseudo, string $expireLe): void
    {
        $this->connexion()->executeStatement(
            'INSERT INTO joueur (id, pseudo, cree_le, expire_le) VALUES (:id, :pseudo, :cree_le, :expire_le)',
            ['id' => $id, 'pseudo' => $pseudo, 'cree_le' => '2026-12-20 12:00:00.000000', 'expire_le' => $expireLe],
        );
    }
}
