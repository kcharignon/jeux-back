<?php

declare(strict_types=1);

namespace App\Tests\Jeu\Domain;

use App\Jeu\Domain\Model\PartieId;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\TestCase;

final class PartieIdTest extends TestCase
{
    public function testAccepteUnUuidV7(): void
    {
        self::assertSame(ControlledUuidGenerator::identifiant(1), PartieId::depuis(ControlledUuidGenerator::identifiant(1))->valeur());
    }

    public function testRefuseToutCeQuiNEstPasUnUuidV7(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PartieId::depuis('pas-un-uuid');
    }
}
