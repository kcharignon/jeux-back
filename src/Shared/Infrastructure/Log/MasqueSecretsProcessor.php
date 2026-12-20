<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Log;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;

/**
 * Filet de securite des journaux (ADR 0007 point 10) : l'uuid d'un joueur est son secret, il ne doit jamais s'ecrire dans un
 * journal, meme par accident dans un message d'exception. Tout ce qui ressemble a un uuid ou a un en-tete `Bearer` est masque
 * dans le message et dans les valeurs texte du contexte.
 */
#[AsMonologProcessor]
final class MasqueSecretsProcessor
{
    private const UUID = '/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i';
    private const BEARER = '/Bearer\s+\S+/i';

    public function __invoke(LogRecord $enregistrement): LogRecord
    {
        $contexte = [];
        foreach ($enregistrement->context as $cle => $valeur) {
            $contexte[$cle] = is_string($valeur) ? $this->masquer($valeur) : $valeur;
        }

        return $enregistrement->with(message: $this->masquer($enregistrement->message), context: $contexte);
    }

    private function masquer(string $texte): string
    {
        return preg_replace([self::BEARER, self::UUID], ['Bearer [masque]', '[uuid masque]'], $texte) ?? $texte;
    }
}
