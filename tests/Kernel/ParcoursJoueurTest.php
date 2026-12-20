<?php

declare(strict_types=1);

namespace App\Tests\Kernel;

use App\Tests\Helper\Base\ApiTestCase;
use App\Tests\Helper\Clock\FrozenClock;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bout en bout (JB-005) : la requete traverse le vrai noyau, la vraie securite, les vrais bus et la vraie base.
 * Le temps est celui d'une horloge figee que le test avance.
 */
final class ParcoursJoueurTest extends ApiTestCase
{
    public function testCreerUnJoueurPuisSeRetrouverAvecSonUuid(): void
    {
        // When un proche tape son pseudo
        $creation = $this->appeler('POST', '/api/v1/joueurs', ['pseudo' => '  Léa  ']);

        // Then 201, Location, pas de cache, et les trois cles du contrat
        self::assertSame(201, $creation->getStatusCode());
        self::assertSame('/api/v1/moi', $creation->headers->get('Location'));
        self::assertStringContainsString('no-store', (string) $creation->headers->get('Cache-Control'));
        $joueur = $this->json($creation);
        self::assertSame(['id', 'pseudo', 'expireLe'], array_keys($joueur));
        self::assertSame('Léa', $joueur['pseudo']);
        self::assertSame('2026-12-20T20:00:00+00:00', $joueur['expireLe']);

        // When il rafraichit la page : il envoie son uuid
        $moi = $this->appeler('GET', '/api/v1/moi', null, $this->bearer($this->id($joueur)));

        // Then il retrouve son pseudo et aucune salle
        self::assertSame(200, $moi->getStatusCode());
        self::assertSame(['pseudo' => 'Léa', 'salleCourante' => null], $this->json($moi));
    }

    public function testLUuidEstAcceptePeuImporteLaCasseDeSesLettres(): void
    {
        // Given un joueur
        $id = $this->creerJoueur('Léa');

        // When le front envoie l'uuid en majuscules
        $moi = $this->appeler('GET', '/api/v1/moi', null, $this->bearer(strtoupper($id)));

        // Then il est reconnu
        self::assertSame(200, $moi->getStatusCode());
    }

    public function testAbsentMalFormeInconnuOuExpireDonnentExactementLaMemeReponse(): void
    {
        // Given un joueur qui a expire (9 h plus tard) et un uuid jamais vu
        $expire = $this->creerJoueur('Léa');
        $this->horloge()->avancerDe('9 hours');

        $cas = [
            'sans en-tete' => [],
            'mauvais schema' => ['Authorization' => 'Basic abc'],
            'pas un uuid' => ['Authorization' => 'Bearer pas-un-uuid'],
            'uuid inconnu' => ['Authorization' => 'Bearer 018f0000-0000-7000-8000-000000000001'],
            'uuid expire' => ['Authorization' => 'Bearer '.$expire],
        ];

        // When chacun appelle une route protegee
        $reponses = array_map(fn (array $entetes): Response => $this->appeler('GET', '/api/v1/moi', null, $entetes), $cas);

        // Then 401 NON_AUTHENTIFIE, meme corps, memes en-tetes : rien ne dit pourquoi
        foreach ($reponses as $nom => $reponse) {
            self::assertSame(401, $reponse->getStatusCode(), $nom);
            self::assertSame('{"error":{"message":"NON_AUTHENTIFIE"}}', $reponse->getContent(), $nom);
            self::assertSame('Bearer', $reponse->headers->get('WWW-Authenticate'), $nom);
            self::assertStringContainsString('no-store', (string) $reponse->headers->get('Cache-Control'), $nom);
            self::assertStringNotContainsString($expire, $reponse->getContent(), $nom);
        }
    }

    public function testUneRouteProtegeeExigeUnIdentifiantMaisUneRouteInconnueRepond404(): void
    {
        // Given un joueur
        $id = $this->creerJoueur('Léa');

        // When on appelle une methode qui n'existe pas sur une route protegee, sans puis avec identifiant
        $sans = $this->appeler('DELETE', '/api/v1/moi');
        $avec = $this->appeler('DELETE', '/api/v1/moi', null, $this->bearer($id));
        $inconnue = $this->appeler('GET', '/api/v1/inconnu', null, $this->bearer($id));

        // Then 405 pour la methode (le routeur repond avant la securite), 404 REQUETE_INVALIDE pour la route
        self::assertSame(405, $sans->getStatusCode());
        self::assertSame(405, $avec->getStatusCode());
        self::assertSame(404, $inconnue->getStatusCode());
        self::assertSame(['error' => ['message' => 'REQUETE_INVALIDE']], $this->json($inconnue));
    }

    public function testUnJoueurActifVoitSaVieRepousseQuandIlLuiResteMoinsDeQuatreHeures(): void
    {
        // Given un joueur cree a midi (il expire a 20 h)
        $id = $this->creerJoueur('Léa');

        // When il revient 1 h plus tard : il lui reste 7 h
        $this->horloge()->avancerDe('1 hour');
        $this->appeler('GET', '/api/v1/moi', null, $this->bearer($id));

        // Then rien n'est reecrit
        self::assertSame('2026-12-20 20:00:00', $this->expiration($id));

        // When il revient a 17 h : il lui reste 3 h
        $this->horloge()->avancerDe('4 hours');
        $moi = $this->appeler('GET', '/api/v1/moi', null, $this->bearer($id));

        // Then sa vie est repoussee de 8 h a partir de maintenant (01 h le lendemain), et il est toujours reconnu
        self::assertSame(200, $moi->getStatusCode());
        self::assertSame('2026-12-21 01:00:00', $this->expiration($id));
    }

    public function testUnJoueurQuiNeRevientPasExpireApresHuitHeures(): void
    {
        // Given un joueur cree a midi
        $id = $this->creerJoueur('Léa');

        // When il revient a 20 h pile (l'expiration est exclusive)
        $this->horloge()->avancerDe('8 hours');
        $moi = $this->appeler('GET', '/api/v1/moi', null, $this->bearer($id));

        // Then son uuid est inconnu
        self::assertSame(401, $moi->getStatusCode());
    }

    /**
     * @return iterable<string, array{string|array<string, mixed>|null, int, string}> corps, statut attendu, code attendu
     */
    public static function corpsRefuses(): iterable
    {
        yield 'pseudo trop court' => [['pseudo' => 'a'], 422, 'PSEUDO_INVALIDE'];
        yield 'pseudo trop long' => [['pseudo' => str_repeat('a', 21)], 422, 'PSEUDO_INVALIDE'];
        yield 'pseudo avec un caractere invisible' => [['pseudo' => "Le\u{200B}a"], 422, 'PSEUDO_INVALIDE'];
        yield 'pseudo vide' => [['pseudo' => ''], 422, 'PSEUDO_INVALIDE'];
        yield 'pseudo absent' => [[], 400, 'REQUETE_INVALIDE'];
        yield 'pseudo qui n\'est pas du texte' => [['pseudo' => 12], 400, 'REQUETE_INVALIDE'];
        yield 'JSON illisible' => ['{pseudo', 400, 'REQUETE_INVALIDE'];
        yield 'pas de corps' => [null, 400, 'REQUETE_INVALIDE'];
    }

    /**
     * @param string|array<string, mixed>|null $corps
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('corpsRefuses')]
    public function testUnCorpsRefuseDonneLeBonStatutEtLeBonCode(string|array|null $corps, int $statut, string $code): void
    {
        // When on poste un corps invalide
        $reponse = is_string($corps) ? $this->appelerBrut('POST', '/api/v1/joueurs', $corps) : $this->appeler('POST', '/api/v1/joueurs', $corps);

        // Then le statut et le code du contrat, sans detail ; et rien n'est cree
        self::assertSame($statut, $reponse->getStatusCode());
        self::assertSame(['error' => ['message' => $code]], $this->json($reponse));
        self::assertSame(0, $this->compter());
    }

    public function testAucuneReponseHormisLaCreationNeContientLUuid(): void
    {
        // Given un joueur
        $id = $this->creerJoueur('Léa');

        // When on balaye des reponses de toute nature
        $reponses = [
            $this->appeler('GET', '/api/v1/moi', null, $this->bearer($id)),
            $this->appeler('GET', '/api/v1/inconnu', null, $this->bearer($id)),
            $this->appeler('GET', '/api/v1/moi'),
            $this->appeler('POST', '/api/v1/joueurs', ['pseudo' => 'a']),
            $this->appeler('GET', '/api/v1/health'),
            $this->appeler('DELETE', '/api/v1/moi', null, $this->bearer($id)),
        ];

        // Then l'uuid n'est ni dans le corps ni dans un en-tete
        foreach ($reponses as $reponse) {
            self::assertStringNotContainsString($id, (string) $reponse->getContent());
            self::assertStringNotContainsString($id, (string) $reponse->headers);
        }
    }

    public function testLaCreationDeJoueursEstPlafonneeParAdresse(): void
    {
        // When une meme adresse cree 30 joueurs dans la minute
        for ($i = 1; $i <= 30; ++$i) {
            self::assertSame(201, $this->appeler('POST', '/api/v1/joueurs', ['pseudo' => 'Joueur'.$i])->getStatusCode(), 'creation '.$i);
        }
        $trente_et_unieme = $this->appeler('POST', '/api/v1/joueurs', ['pseudo' => 'Joueur31']);

        // Then la 31e est refusee avec Retry-After, et rien n'est cree pour elle
        self::assertSame(429, $trente_et_unieme->getStatusCode());
        self::assertSame(['error' => ['message' => 'TROP_DE_REQUETES']], $this->json($trente_et_unieme));
        self::assertGreaterThanOrEqual(1, (int) $trente_et_unieme->headers->get('Retry-After'));
        self::assertSame(30, $this->compter());
    }

    public function testLesRoutesAuthentifieesSontPlafonneesParJoueur(): void
    {
        // Given deux joueurs
        $a = $this->creerJoueur('Alice');
        $b = $this->creerJoueur('Bruno');

        // When Alice appelle 60 fois dans la minute
        for ($i = 1; $i <= 60; ++$i) {
            self::assertSame(200, $this->appeler('GET', '/api/v1/moi', null, $this->bearer($a))->getStatusCode(), 'appel '.$i);
        }

        // Then son 61e appel est refuse, celui de Bruno passe encore
        self::assertSame(429, $this->appeler('GET', '/api/v1/moi', null, $this->bearer($a))->getStatusCode());
        self::assertSame(200, $this->appeler('GET', '/api/v1/moi', null, $this->bearer($b))->getStatusCode());
    }

    public function testLaSanteNEstJamaisPlafonnee(): void
    {
        for ($i = 1; $i <= 80; ++$i) {
            self::assertSame(204, $this->appeler('GET', '/api/v1/health')->getStatusCode());
        }
    }

    // ------------------------------------------------------------------ aides

    /** @return array{Authorization: string} */
    private function bearer(string $uuid): array
    {
        return ['Authorization' => 'Bearer '.$uuid];
    }

    /** @param array<string, mixed> $joueur */
    private function id(array $joueur): string
    {
        self::assertIsString($joueur['id']);

        return $joueur['id'];
    }

    private function creerJoueur(string $pseudo): string
    {
        $reponse = $this->appeler('POST', '/api/v1/joueurs', ['pseudo' => $pseudo]);
        self::assertSame(201, $reponse->getStatusCode());

        return $this->id($this->json($reponse));
    }

    private function horloge(): FrozenClock
    {
        $horloge = self::getContainer()->get(FrozenClock::class);
        self::assertInstanceOf(FrozenClock::class, $horloge);

        return $horloge;
    }

    private function connexion(): Connection
    {
        $connexion = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connexion);

        return $connexion;
    }

    private function compter(): int
    {
        $total = $this->connexion()->fetchOne('SELECT count(*) FROM joueur');
        self::assertIsNumeric($total);

        return (int) $total;
    }

    private function expiration(string $id): string
    {
        $valeur = $this->connexion()->fetchOne('SELECT expire_le FROM joueur WHERE id = :id', ['id' => $id]);
        self::assertIsString($valeur);

        return substr($valeur, 0, 19);
    }
}
