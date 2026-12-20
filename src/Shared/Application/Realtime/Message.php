<?php

declare(strict_types=1);

namespace App\Shared\Application\Realtime;

/**
 * Un message du protocole temps reel (docs/realtime/protocole.md) : l'enveloppe `v`, `type`, `id`, `seq`, `payload`.
 * Le contenu est valide par le schema du type (`docs/realtime/schemas/`) a l'entree ; a la sortie, un test valide chaque
 * message que le serveur peut emettre.
 */
final readonly class Message
{
    public const VERSION = 1;

    /** @param array<string, mixed> $payload */
    public function __construct(
        public string $type,
        public array $payload = [],
        public ?string $id = null,
        public ?int $seq = null,
    ) {
    }

    public function versJson(): string
    {
        $enveloppe = ['v' => self::VERSION, 'type' => $this->type];
        if (null !== $this->id) {
            $enveloppe['id'] = $this->id;
        }
        if (null !== $this->seq) {
            $enveloppe['seq'] = $this->seq;
        }
        // Un payload vide est un objet `{}`, pas une liste `[]` (le schema exige un objet).
        $enveloppe['payload'] = [] === $this->payload ? new \stdClass() : $this->payload;

        return json_encode($enveloppe, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }
}
