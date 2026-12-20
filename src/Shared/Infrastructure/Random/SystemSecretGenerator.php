<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Random;

use App\Shared\Domain\Interface\SecretGenerator;

final readonly class SystemSecretGenerator implements SecretGenerator
{
    public function generer(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }
}
