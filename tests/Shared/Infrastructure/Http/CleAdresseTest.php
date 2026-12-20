<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Http;

use App\Shared\Infrastructure\Http\CleAdresse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CleAdresseTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function adresses(): iterable
    {
        yield 'IPv4' => ['203.0.113.7', 'v4:203.0.113.7'];
        yield 'IPv6 : le prefixe /64 compte' => ['2001:db8:1:2:aaaa:bbbb:cccc:dddd', 'v6:20010db800010002'];
        yield 'IPv6 du meme /64' => ['2001:db8:1:2::1', 'v6:20010db800010002'];
        yield 'IPv6 d\'un autre /64' => ['2001:db8:1:3::1', 'v6:20010db800010003'];
        yield 'IPv4 ecrite en IPv6' => ['::ffff:203.0.113.7', 'v4:203.0.113.7'];
        yield 'adresse illisible' => ['pas une adresse', 'inconnue'];
        yield 'adresse absente' => [null, 'inconnue'];
    }

    #[DataProvider('adresses')]
    public function testLaCleRegroupeLesAdressesDUnMemeReseau(?string $adresse, string $attendu): void
    {
        self::assertSame($attendu, CleAdresse::depuis($adresse));
    }
}
