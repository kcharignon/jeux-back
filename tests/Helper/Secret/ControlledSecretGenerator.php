<?php

declare(strict_types=1);

namespace App\Tests\Helper\Secret;

use App\Shared\Domain\Interface\SecretGenerator;

/** Rend, dans l'ordre, les secrets fournis par le test ; echoue bruyamment s'il en manque. */
final class ControlledSecretGenerator implements SecretGenerator
{
    /** @var list<string> */
    private array $restants;

    public function __construct(string ...$secrets)
    {
        $this->restants = array_values($secrets);
    }

    /** Un secret de la bonne forme (43 caracteres base64url) et stable pour le numero donne. */
    public static function secret(int $numero): string
    {
        return str_pad('secret'.$numero, 43, 'x');
    }

    public function generer(): string
    {
        return array_shift($this->restants) ?? throw new \LogicException('ControlledSecretGenerator epuise : fournir plus de secrets au test.');
    }
}
