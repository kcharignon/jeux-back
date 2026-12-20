<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Realtime;

use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Assert;

/**
 * Chaque message que le serveur emet est rejoue contre le schema de son type (docs/realtime/schemas/) : le contrat que le
 * front fige. Un message qui sort du contrat fait echouer le test qui l'a recu.
 */
final class SchemasDuProtocole
{
    private const BASE = 'https://soiree-jeux.kantin.eu/schemas/realtime/v1/';

    /** @return array<string, mixed> le message decode */
    public static function verifier(string $json): array
    {
        $message = json_decode($json, false, 512, \JSON_THROW_ON_ERROR);
        Assert::assertInstanceOf(\stdClass::class, $message);
        Assert::assertIsString($message->type);

        $validateur = new Validator();
        $validateur->resolver()?->registerPrefix(self::BASE, __DIR__.'/../../../../docs/realtime/schemas');
        $resultat = $validateur->validate($message, self::BASE.$message->type.'.json');
        Assert::assertTrue($resultat->isValid(), sprintf("Message hors contrat (%s) : %s\n%s", $message->type, $json, (string) json_encode($resultat->error()?->message())));

        $decode = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        Assert::assertIsArray($decode);

        /** @var array<string, mixed> $decode */
        return $decode;
    }
}
