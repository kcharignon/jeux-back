<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use App\Tests\Helper\Base\LanceurDeCommande;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Prouve que `bin/contrat-verifier` laisse passer un contrat conforme et refuse tout ecart entre le code et le
 * contrat convenu avec le front.
 */
final class ContratVerifierTest extends TestCase
{
    private const CONTRAT = <<<'JSON'
        {
          "openapi": "3.0.0",
          "info": {"title": "API", "version": "1.0.0"},
          "tags": [{"name": "Sante", "description": "x"}, {"name": "Moi", "description": "y"}],
          "paths": {
            "/api/v1/health": {"get": {"operationId": "sante", "responses": {"204": {"description": "ok"}}}},
            "/api/v1/moi": {"get": {"operationId": "lireMoi", "responses": {"200": {"description": "ok"}}}}
          },
          "components": {"schemas": {"Moi": {"type": "object", "required": ["a", "b"], "properties": {"a": {"type": "string"}, "b": {"type": "string"}}}}}
        }
        JSON;

    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/contrat-'.bin2hex(random_bytes(6));
        mkdir($this->dossier);
    }

    protected function tearDown(): void
    {
        $fichiers = glob($this->dossier.'/*');
        foreach (false === $fichiers ? [] : $fichiers as $fichier) {
            unlink($fichier);
        }
        rmdir($this->dossier);
    }

    /**
     * Le « contrat genere » est le contrat convenu, modifie par un remplacement textuel (`avant` => `apres`).
     *
     * @return iterable<string, array{string, string, bool, int, string}> avant, apres, mode complet, code attendu, extrait de sortie
     */
    public static function scenarios(): iterable
    {
        yield 'ordre de required sans importance' => ['"required": ["a", "b"]', '"required": ["b", "a"]', false, 0, 'Contrat conforme (2 operation(s)'];
        yield 'une operation codee differe du contrat' => ['"200": {"description": "ok"}', '"200": {"description": "autre"}', false, 1, '/paths/GET /api/v1/moi/responses/200/description'];
        yield 'une operation codee absente du contrat' => ['"paths": {', '"paths": {"/api/v1/nouveau": {"post": {"operationId": "nouveau", "responses": {"200": {"description": "ok"}}}},', false, 1, '/paths/POST /api/v1/nouveau : present dans le code, absent du contrat'];
        yield 'un schema genere a une propriete de plus' => ['"b": {"type": "string"}}}', '"b": {"type": "string"}, "c": {"type": "integer"}}}', false, 1, '/components/schemas/Moi/properties/c : present dans le code, absent du contrat'];
        yield 'mode complet : tout est la' => ['"ok"', '"ok"', true, 0, 'Contrat conforme (2 operation(s)'];
    }

    #[DataProvider('scenarios')]
    public function testLeContratGenereDoitEtreIdentiqueAuContratConvenu(string $avant, string $apres, bool $complet, int $codeAttendu, string $extrait): void
    {
        // Given un contrat convenu et un contrat genere, identique a un detail pres
        file_put_contents($this->dossier.'/contrat.json', self::CONTRAT);
        file_put_contents($this->dossier.'/genere.json', str_replace($avant, $apres, self::CONTRAT));

        // When on les compare
        $resultat = $this->verifier($complet);

        // Then le code de sortie est celui attendu et le message dit precisement l'ecart
        self::assertSame($codeAttendu, $resultat['code'], $resultat['sortie']);
        self::assertStringContainsString($extrait, $resultat['sortie']);
    }

    public function testUneOperationDuContratPasEncoreCodeeEstAnnonceeSansEchec(): void
    {
        // Given un code qui ne produit pas encore la route /moi du contrat
        file_put_contents($this->dossier.'/contrat.json', self::CONTRAT);
        file_put_contents($this->dossier.'/genere.json', $this->sansOperationMoi());

        // When on verifie en mode normal
        $resultat = $this->verifier(false);

        // Then c'est conforme, et la route a venir est nommee
        self::assertSame(0, $resultat['code'], $resultat['sortie']);
        self::assertStringContainsString('A venir (dans le contrat, pas encore codees) : GET /api/v1/moi', $resultat['sortie']);
    }

    public function testEnModeCompletUneOperationOuUnSchemaManquantEstUnEcart(): void
    {
        // Given un code qui ne produit ni la route /moi ni aucun schema
        file_put_contents($this->dossier.'/contrat.json', self::CONTRAT);
        file_put_contents($this->dossier.'/genere.json', json_encode(['openapi' => '3.0.0', 'info' => ['title' => 'API', 'version' => '1.0.0'], 'tags' => [['name' => 'Sante', 'description' => 'x']], 'paths' => ['/api/v1/health' => ['get' => ['operationId' => 'sante', 'responses' => ['204' => ['description' => 'ok']]]]]], JSON_THROW_ON_ERROR));

        // When on verifie en mode complet
        $resultat = $this->verifier(true);

        // Then les deux manques sont nommes
        self::assertSame(1, $resultat['code'], $resultat['sortie']);
        self::assertStringContainsString('GET /api/v1/moi : dans le contrat, pas encore codee', $resultat['sortie']);
        self::assertStringContainsString('/components/schemas/Moi : dans le contrat, absent du code', $resultat['sortie']);
        self::assertStringContainsString('/tags/Moi : dans le contrat, absente du code', $resultat['sortie']);
    }

    public function testUnFichierIntrouvableEstUnMauvaisUsage(): void
    {
        // When on pointe des fichiers qui n'existent pas
        $resultat = $this->verifier(false);

        // Then code 2, pas un faux « conforme »
        self::assertSame(2, $resultat['code']);
    }

    private function sansOperationMoi(): string
    {
        $contrat = json_decode(self::CONTRAT, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($contrat);
        $chemins = $contrat['paths'] ?? null;
        self::assertIsArray($chemins);
        unset($chemins['/api/v1/moi']);
        $contrat['paths'] = $chemins;
        $contrat['tags'] = [['name' => 'Sante', 'description' => 'x']]; // nelmio ne rend que les etiquettes des operations codees

        return json_encode($contrat, JSON_THROW_ON_ERROR);
    }

    /** @return array{code: int, sortie: string} */
    private function verifier(bool $complet): array
    {
        $commande = [PHP_BINARY, __DIR__.'/../../bin/contrat-verifier', $this->dossier.'/genere.json', $this->dossier.'/contrat.json'];
        if ($complet) {
            $commande[] = '--complet';
        }

        return LanceurDeCommande::lancer($commande, $this->dossier);
    }
}
