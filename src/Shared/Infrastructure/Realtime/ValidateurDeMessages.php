<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Realtime;

use App\Shared\Application\Realtime\Message;
use Opis\JsonSchema\Validator;

/**
 * Lit un message du client : JSON, enveloppe, version, puis le schema DE SON TYPE (docs/realtime/schemas/, le contrat que le
 * front rejoue). Seuls les types dont le schema dit `client vers serveur` sont acceptes ; tout le reste est refuse sans
 * effet. Aucun message n'arrive a un handler sans avoir passe ici.
 */
final class ValidateurDeMessages
{
    public const BASE = 'https://soiree-jeux.kantin.eu/schemas/realtime/v1/';
    private const PROFONDEUR = 16;

    private readonly Validator $validateur;
    /** @var list<string> */
    private readonly array $typesDuClient;

    public function __construct(private readonly string $dossierDesSchemas)
    {
        $this->validateur = new Validator();
        $this->validateur->resolver()?->registerPrefix(self::BASE, $dossierDesSchemas);

        $types = [];
        $fichiers = glob($dossierDesSchemas.'/*.json');
        foreach (false === $fichiers ? [] : $fichiers as $fichier) {
            $schema = json_decode((string) file_get_contents($fichier), true, 512, \JSON_THROW_ON_ERROR);
            if (is_array($schema) && 'client vers serveur' === ($schema['x-sens'] ?? null)) {
                $types[] = basename($fichier, '.json');
            }
        }
        $this->typesDuClient = $types;
    }

    /** @throws MessageRefuse `REQUETE_INVALIDE` ou `VERSION_NON_SUPPORTEE` */
    public function lire(string $texte): Message
    {
        try {
            $brut = json_decode($texte, false, self::PROFONDEUR, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new MessageRefuse('REQUETE_INVALIDE');
        }
        if (!$brut instanceof \stdClass || !is_string($brut->type ?? null)) {
            throw new MessageRefuse('REQUETE_INVALIDE');
        }

        $id = is_string($brut->id ?? null) && 1 === preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $brut->id) ? $brut->id : null;
        if (!isset($brut->v) || !is_int($brut->v)) {
            throw new MessageRefuse('REQUETE_INVALIDE', $id);
        }
        if (Message::VERSION !== $brut->v) {
            throw new MessageRefuse('VERSION_NON_SUPPORTEE', $id);
        }
        if (!in_array($brut->type, $this->typesDuClient, true)) {
            throw new MessageRefuse('REQUETE_INVALIDE', $id);
        }
        if (!$this->validateur->validate($brut, self::BASE.$brut->type.'.json')->isValid()) {
            throw new MessageRefuse('REQUETE_INVALIDE', $id);
        }

        /** @var array{type: string, id?: string, seq?: int, payload: array<string, mixed>} $message */
        $message = json_decode($texte, true, self::PROFONDEUR, \JSON_THROW_ON_ERROR);

        return new Message($message['type'], $message['payload'], $message['id'] ?? null, $message['seq'] ?? null);
    }
}
