<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Le contrat WebSocket (docs/realtime/) tient debout : chaque schema accepte ses exemples valides et refuse ses exemples
 * invalides, chaque message du catalogue est documente. Le front rejoue les MEMES fichiers (ADR 0005) : un exemple ne
 * change qu'avec son schema, dans le meme commit.
 */
final class ProtocoleTempsReelTest extends TestCase
{
    private const BASE = 'https://soiree-jeux.kantin.eu/schemas/realtime/v1/';
    private const RACINE = __DIR__.'/../../docs/realtime';

    /** @return iterable<string, array{string}> */
    public static function messages(): iterable
    {
        foreach (self::typesDeMessages() as $type) {
            yield $type => [$type];
        }
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function exemples(): iterable
    {
        foreach (self::typesDeMessages() as $type) {
            foreach (self::fichiers(self::RACINE.'/examples/'.$type.'/*.json') as $fichier) {
                $nom = basename($fichier, '.json');
                yield $type.' / '.$nom => [$type, $fichier, str_starts_with($nom, 'valide-')];
            }
        }
    }

    #[DataProvider('exemples')]
    public function testUnExempleEstAccepteOuRefuseSelonSonNom(string $type, string $fichier, bool $valide): void
    {
        // Given le schema du message et un exemple dont le nom dit s'il doit passer
        $message = json_decode((string) file_get_contents($fichier), false, 512, \JSON_THROW_ON_ERROR);

        // When on le valide
        $resultat = $this->validateur()->validate($message, self::BASE.$type.'.json');

        // Then il passe si et seulement si son nom commence par « valide- »
        self::assertSame($valide, $resultat->isValid(), basename($fichier).' : '.(null === $resultat->error() ? 'accepte' : $resultat->error()->message()));
    }

    #[DataProvider('messages')]
    public function testChaqueMessageADesExemplesValidesEtInvalidesEtEstDocumente(string $type): void
    {
        // Given le schema d'un message
        $schema = json_decode((string) file_get_contents(self::RACINE.'/schemas/'.$type.'.json'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($schema);

        // Then il porte son identifiant, son sens, le nom du message et la version 1
        self::assertSame(self::BASE.$type.'.json', $schema['$id']);
        self::assertContains($schema['x-sens'], ['client vers serveur', 'serveur vers client']);
        $proprietes = $schema['properties'];
        self::assertIsArray($proprietes);
        self::assertEquals(['const' => $type], $proprietes['type']);
        self::assertEquals(['const' => 1], $proprietes['v']);
        self::assertFalse($schema['additionalProperties'], 'une enveloppe ne porte que ses champs : le contrat ne s\'elargit pas en silence');

        // Et il a au moins un exemple valide et un invalide
        $noms = array_map(static fn (string $f): string => basename($f), self::fichiers(self::RACINE.'/examples/'.$type.'/*.json'));
        self::assertNotSame([], array_filter($noms, static fn (string $n): bool => str_starts_with($n, 'valide-')), $type.' : aucun exemple valide');
        self::assertNotSame([], array_filter($noms, static fn (string $n): bool => str_starts_with($n, 'invalide-')), $type.' : aucun exemple invalide');

        // Et le protocole le documente
        self::assertStringContainsString('`'.$type.'`', (string) file_get_contents(self::RACINE.'/protocole.md'));
    }

    public function testAucunExempleNEstOrphelinEtAucunNomNEstAmbigu(): void
    {
        // Given les dossiers d'exemples
        $dossiers = array_map('basename', self::fichiers(self::RACINE.'/examples/*', \GLOB_ONLYDIR));

        // Then chacun correspond a un schema, et chaque fichier est « valide-... » ou « invalide-... »
        self::assertEqualsCanonicalizing(self::typesDeMessages(), $dossiers);
        foreach (self::fichiers(self::RACINE.'/examples/*/*') as $fichier) {
            self::assertMatchesRegularExpression('/^(valide|invalide)-[a-z0-9-]+\.json$/D', basename($fichier));
        }
    }

    public function testAucunExempleValideNeContientDeJoueurIdNiDUuid(): void
    {
        // Un message du serveur ne porte jamais l'uuid d'un joueur (secret) ; un client n'en envoie pas non plus.
        foreach (self::fichiers(self::RACINE.'/examples/*/valide-*.json') as $fichier) {
            // Seul l'identifiant d'une PARTIE est un uuid public (`partieId`, `partie.id`) ; celui d'un joueur ne l'est jamais.
            $sansPartie = preg_replace('/"(partieId|id)":\s*"[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[0-9a-f-]{17}"/', '"id": "-"', (string) file_get_contents($fichier));
            self::assertDoesNotMatchRegularExpression('/[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}/', (string) $sansPartie, $fichier);
            self::assertStringNotContainsString('joueurId', (string) file_get_contents($fichier), $fichier);
        }
    }

    /** @return list<string> */
    private static function typesDeMessages(): array
    {
        $types = [];
        foreach (self::fichiers(self::RACINE.'/schemas/*.json') as $fichier) {
            if ('commun' !== basename($fichier, '.json')) {
                $types[] = basename($fichier, '.json');
            }
        }
        sort($types);

        return $types;
    }

    /** @return list<string> */
    private static function fichiers(string $motif, int $options = 0): array
    {
        $fichiers = glob($motif, $options);

        return false === $fichiers ? [] : $fichiers;
    }

    private function validateur(): Validator
    {
        $validateur = new Validator();
        $validateur->resolver()?->registerPrefix(self::BASE, self::RACINE.'/schemas');

        return $validateur;
    }
}
