<?php

declare(strict_types=1);

namespace App\Tests\Kernel;

use App\Tests\Helper\Base\ApiTestCase;
use App\Tests\Helper\Clock\FrozenClock;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bout en bout (JB-006) : vrai noyau, vraie securite, vrais bus (dont la transaction), vraie base. L'horloge est figee a
 * midi et le test l'avance. Les joueurs sont crees par l'API, comme le fait le front.
 */
final class ParcoursSalleTest extends ApiTestCase
{
    public function testLeParcoursDeDeuxAmis(): void
    {
        // Given deux proches qui ont chacun un pseudo
        $alice = $this->creerJoueur('Alice');
        $bruno = $this->creerJoueur('Bruno');

        // When Alice cree une salle
        $creation = $this->appeler('POST', '/api/v1/salles', null, $this->bearer($alice));

        // Then 201, Location, et elle seule est dans la salle, hote, et c'est « moi »
        self::assertSame(201, $creation->getStatusCode());
        $salle = $this->json($creation);
        $code = $this->code($salle);
        self::assertSame('/api/v1/salles/'.$code, $creation->headers->get('Location'));
        self::assertSame(8, $salle['capacite']);
        self::assertSame('2026-12-20T20:00:00+00:00', $salle['expireLe']);
        self::assertSame([['pseudo' => 'Alice', 'estHote' => true, 'estMoi' => true]], $this->sansId($this->liste($salle)));
        self::assertSame(1, $salle['seq'], 'le journal commence par l\'arrivee de l\'hote');
        self::assertMatchesRegularExpression('/^[ABCDEFGHJKMNPQRSTUVWXYZ2-9]{6}$/', $code);

        // When Bruno ouvre le lien (code en minuscules, comme tape a la main) avec le pseudo de son joueur
        $rejoindre = $this->appeler('POST', '/api/v1/salles/'.strtolower($code).'/rejoindre', null, $this->bearer($bruno));

        // Then 200, deux joueurs dans l'ordre d'arrivee, et « moi » est Bruno
        self::assertSame(200, $rejoindre->getStatusCode());
        self::assertSame(
            [['pseudo' => 'Alice', 'estHote' => true, 'estMoi' => false], ['pseudo' => 'Bruno', 'estHote' => false, 'estMoi' => true]],
            $this->sansId($this->liste($this->json($rejoindre))),
        );

        // When Bruno « rafraichit » : il rejoint a nouveau, en tapant un autre pseudo
        $retour = $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', ['pseudo' => 'Zoe'], $this->bearer($bruno));

        // Then il retrouve sa place et son pseudo d'origine
        self::assertSame(200, $retour->getStatusCode());
        self::assertSame(['Alice', 'Bruno'], array_column($this->liste($this->json($retour)), 'pseudo'));

        // When Bruno rouvre l'application : /moi lui rend sa salle
        $moi = $this->json($this->appeler('GET', '/api/v1/moi', null, $this->bearer($bruno)));
        self::assertSame('Bruno', $moi['pseudo']);
        self::assertSame($code, $this->code($this->salleDe($moi)));

        // When Alice (hote) quitte
        $quitter = $this->appeler('POST', '/api/v1/salles/'.$code.'/quitter', null, $this->bearer($alice));

        // Then 204, Bruno est hote, Alice n'est plus nulle part
        self::assertSame(204, $quitter->getStatusCode());
        self::assertSame([['pseudo' => 'Bruno', 'estHote' => true, 'estMoi' => true]], $this->sansId($this->liste($this->json($this->appeler('GET', '/api/v1/salles/'.$code, null, $this->bearer($bruno))))));
        self::assertNull($this->json($this->appeler('GET', '/api/v1/moi', null, $this->bearer($alice)))['salleCourante']);
        self::assertSame(403, $this->appeler('GET', '/api/v1/salles/'.$code, null, $this->bearer($alice))->getStatusCode());

        // When Bruno, le dernier, quitte : la salle disparait
        self::assertSame(204, $this->appeler('POST', '/api/v1/salles/'.$code.'/quitter', null, $this->bearer($bruno))->getStatusCode());
        self::assertSame(404, $this->appeler('GET', '/api/v1/salles/'.$code, null, $this->bearer($bruno))->getStatusCode());
        self::assertSame(0, $this->compter('salle'));
        self::assertSame(0, $this->compter('membre_salle'));
    }

    public function testUneSalleDePlusDeHuitHeuresNExistePlusPourPersonne(): void
    {
        // Given Alice et Bruno dans une salle creee a midi
        $alice = $this->creerJoueur('Alice');
        $bruno = $this->creerJoueur('Bruno');
        $code = $this->code($this->json($this->appeler('POST', '/api/v1/salles', null, $this->bearer($alice))));
        $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, $this->bearer($bruno));

        // When on arrive a 20 h pile : la salle a expire. Alice revient (ses 8 h de joueur ont ete repoussees par ses requetes) :
        // son uuid est encore connu tant que sa salle vivait, mais le joueur n'a plus de salle et le code ne mene nulle part
        $this->horloge()->avancerDe('7 hours');
        $this->appeler('GET', '/api/v1/moi', null, $this->bearer($alice));
        $this->horloge()->avancerDe('1 hour');

        // Then la salle est introuvable pour tous, /moi ne la montre plus, rejoindre la voit introuvable
        self::assertSame(404, $this->appeler('GET', '/api/v1/salles/'.$code, null, $this->bearer($alice))->getStatusCode());
        self::assertNull($this->json($this->appeler('GET', '/api/v1/moi', null, $this->bearer($alice)))['salleCourante']);
        $rejoindre = $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, $this->bearer($alice));
        self::assertSame(404, $rejoindre->getStatusCode());
        self::assertSame(['error' => ['message' => 'SALLE_INTROUVABLE']], $this->json($rejoindre));
        // quitter ne se plaint pas
        self::assertSame(204, $this->appeler('POST', '/api/v1/salles/'.$code.'/quitter', null, $this->bearer($alice))->getStatusCode());
    }

    public function testUnJoueurDansUneSalleNExpireJamaisAvantElle(): void
    {
        // Given un joueur cree a midi (il expire a 20 h) qui cree une salle a 15 h 59 (pas de prolongation automatique : il lui reste 4 h 01)
        $alice = $this->creerJoueur('Alice');
        $this->horloge()->avancerDe('3 hours 59 minutes');
        $code = $this->code($this->json($this->appeler('POST', '/api/v1/salles', null, $this->bearer($alice))));

        // Then la salle expire a 23 h 59... et le joueur aussi, au moins
        self::assertSame('2026-12-20 23:59:00', $this->expirationJoueur($alice));

        // When elle revient a 23 h 30 : elle est toujours reconnue, et sa salle est la
        $this->horloge()->avancerDe('7 hours 31 minutes');
        $moi = $this->appeler('GET', '/api/v1/moi', null, $this->bearer($alice));
        self::assertSame(200, $moi->getStatusCode());
        self::assertSame($code, $this->code($this->salleDe($this->json($moi))));
    }

    public function testLaHuitiemeEtLaNeuviemePersonne(): void
    {
        // Given une salle de 8
        $hote = $this->creerJoueur('Hote');
        $code = $this->code($this->json($this->appeler('POST', '/api/v1/salles', null, $this->bearer($hote))));
        for ($i = 2; $i <= 8; ++$i) {
            self::assertSame(200, $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, $this->bearer($this->creerJoueur('Joueur'.$i)))->getStatusCode(), 'joueur '.$i);
        }

        // When un 9e arrive, alors qu'il est deja dans une autre salle avec un ami
        $neuf = $this->creerJoueur('Neuf');
        $autre = $this->code($this->json($this->appeler('POST', '/api/v1/salles', null, $this->bearer($neuf))));
        $ami = $this->creerJoueur('Ami');
        $this->appeler('POST', '/api/v1/salles/'.$autre.'/rejoindre', null, $this->bearer($ami));
        $refus = $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, $this->bearer($neuf));

        // Then SALLE_PLEINE, et il est toujours dans la sienne, avec son ami
        self::assertSame(409, $refus->getStatusCode());
        self::assertSame(['error' => ['message' => 'SALLE_PLEINE']], $this->json($refus));
        self::assertSame($autre, $this->code($this->salleDe($this->json($this->appeler('GET', '/api/v1/moi', null, $this->bearer($neuf))))));
        self::assertCount(2, $this->liste($this->json($this->appeler('GET', '/api/v1/salles/'.$autre, null, $this->bearer($ami)))));

        // Et l'hote qui revient (rafraichissement) n'est pas refuse alors que la salle est pleine
        self::assertSame(200, $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, $this->bearer($hote))->getStatusCode());
    }

    public function testUnPseudoPrisSeCorrigeSansRepartirDeZero(): void
    {
        // Given deux joueurs nommes pareil (casse et accent pres)
        $lea = $this->creerJoueur('Léa');
        $autre = $this->creerJoueur('LEA');
        $code = $this->code($this->json($this->appeler('POST', '/api/v1/salles', null, $this->bearer($lea))));

        // When le second essaie d'entrer
        $refus = $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, $this->bearer($autre));

        // Then PSEUDO_DEJA_PRIS ; il retape un pseudo et il entre, avec le meme uuid
        self::assertSame(409, $refus->getStatusCode());
        self::assertSame(['error' => ['message' => 'PSEUDO_DEJA_PRIS']], $this->json($refus));
        $reussite = $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', ['pseudo' => 'Léa2'], $this->bearer($autre));
        self::assertSame(200, $reussite->getStatusCode());
        self::assertSame(['Léa', 'Léa2'], array_column($this->liste($this->json($reussite)), 'pseudo'));
    }

    public function testRejoindreUneAutreSalleQuitteLAncienneEtUnRefusNeChangeRien(): void
    {
        // Given Alice dans sa salle avec Bruno ; Chloe dans la sienne
        $alice = $this->creerJoueur('Alice');
        $bruno = $this->creerJoueur('Bruno');
        $chloe = $this->creerJoueur('Chloe');
        $codeA = $this->code($this->json($this->appeler('POST', '/api/v1/salles', null, $this->bearer($alice))));
        $this->appeler('POST', '/api/v1/salles/'.$codeA.'/rejoindre', null, $this->bearer($bruno));
        $codeC = $this->code($this->json($this->appeler('POST', '/api/v1/salles', null, $this->bearer($chloe))));

        // When Alice tente la salle de Chloe avec un pseudo deja pris : refus, elle reste chez elle
        $refus = $this->appeler('POST', '/api/v1/salles/'.$codeC.'/rejoindre', ['pseudo' => 'chloe'], $this->bearer($alice));
        self::assertSame(409, $refus->getStatusCode());
        self::assertSame(['Alice', 'Bruno'], array_column($this->liste($this->json($this->appeler('GET', '/api/v1/salles/'.$codeA, null, $this->bearer($alice)))), 'pseudo'));

        // When elle y entre vraiment
        self::assertSame(200, $this->appeler('POST', '/api/v1/salles/'.$codeC.'/rejoindre', null, $this->bearer($alice))->getStatusCode());

        // Then elle a quitte l'ancienne (ou Bruno est devenu hote) et n'est que dans la nouvelle
        self::assertSame([['pseudo' => 'Bruno', 'estHote' => true, 'estMoi' => true]], $this->sansId($this->liste($this->json($this->appeler('GET', '/api/v1/salles/'.$codeA, null, $this->bearer($bruno))))));
        self::assertSame($codeC, $this->code($this->salleDe($this->json($this->appeler('GET', '/api/v1/moi', null, $this->bearer($alice))))));
        self::assertSame(1, $this->nombreDeSallesDe('Alice'));

        // When elle cree une salle : elle quitte celle de Chloe
        $codeN = $this->code($this->json($this->appeler('POST', '/api/v1/salles', ['pseudo' => 'Alice la boss'], $this->bearer($alice))));
        self::assertNotSame($codeC, $codeN);
        self::assertSame(['Chloe'], array_column($this->liste($this->json($this->appeler('GET', '/api/v1/salles/'.$codeC, null, $this->bearer($chloe)))), 'pseudo'));
        self::assertSame(['Alice la boss'], array_column($this->liste($this->json($this->appeler('GET', '/api/v1/salles/'.$codeN, null, $this->bearer($alice)))), 'pseudo'));
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>|null, int, string}> methode, route, corps, statut, code
     */
    public static function refus(): iterable
    {
        yield 'creer : pseudo trop court' => ['POST', '/api/v1/salles', ['pseudo' => 'a'], 422, 'PSEUDO_INVALIDE'];
        yield 'creer : pseudo invisible' => ['POST', '/api/v1/salles', ['pseudo' => "Le\u{200B}a"], 422, 'PSEUDO_INVALIDE'];
        yield 'creer : pseudo qui n\'est pas du texte' => ['POST', '/api/v1/salles', ['pseudo' => 12], 400, 'REQUETE_INVALIDE'];
        yield 'rejoindre : pseudo invalide' => ['POST', '/api/v1/salles/{code}/rejoindre', ['pseudo' => 'a'], 422, 'PSEUDO_INVALIDE'];
        yield 'rejoindre : code inconnu' => ['POST', '/api/v1/salles/ZZZZZZ/rejoindre', null, 404, 'SALLE_INTROUVABLE'];
        yield 'rejoindre : code mal forme' => ['POST', '/api/v1/salles/abc/rejoindre', null, 404, 'SALLE_INTROUVABLE'];
        yield 'lire : code inconnu' => ['GET', '/api/v1/salles/ZZZZZZ', null, 404, 'SALLE_INTROUVABLE'];
        yield 'lire : code mal forme' => ['GET', '/api/v1/salles/pas-un-code', null, 404, 'SALLE_INTROUVABLE'];
        yield 'lire : pas membre' => ['GET', '/api/v1/salles/{code}', null, 403, 'PAS_DANS_LA_SALLE'];
    }

    /**
     * @param array<string, mixed>|null $corps
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('refus')]
    public function testLesRefusRendentLeBonStatutEtLeBonCode(string $methode, string $route, ?array $corps, int $statut, string $codeErreur): void
    {
        // Given une salle d'Alice et un autre joueur, Bruno, qui n'en est pas membre
        $alice = $this->creerJoueur('Alice');
        $bruno = $this->creerJoueur('Bruno');
        $code = $this->code($this->json($this->appeler('POST', '/api/v1/salles', null, $this->bearer($alice))));

        // When Bruno fait l'appel refuse
        $reponse = $this->appeler($methode, str_replace('{code}', $code, $route), $corps, $this->bearer($bruno));

        // Then le statut et le code du contrat, sans autre detail
        self::assertSame($statut, $reponse->getStatusCode());
        self::assertSame(['error' => ['message' => $codeErreur]], $this->json($reponse));
    }

    public function testSansJetonToutesLesRoutesDeSalleSontRefusees(): void
    {
        foreach ([['POST', '/api/v1/salles'], ['GET', '/api/v1/salles/K7M2QX'], ['POST', '/api/v1/salles/K7M2QX/rejoindre'], ['POST', '/api/v1/salles/K7M2QX/quitter']] as [$methode, $route]) {
            $reponse = $this->appeler($methode, $route);
            self::assertSame(401, $reponse->getStatusCode(), $methode.' '.$route);
            self::assertSame('{"error":{"message":"NON_AUTHENTIFIE"}}', $reponse->getContent());
        }
    }

    public function testAucuneReponseNeContientDIdentifiantDeJoueur(): void
    {
        // Given deux joueurs dans une salle
        $alice = $this->creerJoueur('Alice');
        $bruno = $this->creerJoueur('Bruno');
        $code = $this->code($this->json($this->appeler('POST', '/api/v1/salles', null, $this->bearer($alice))));

        // When on balaye les reponses de toutes les routes de salle, pour chacun
        $reponses = [];
        foreach ([$alice, $bruno] as $joueur) {
            $reponses[] = $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, $this->bearer($joueur));
            $reponses[] = $this->appeler('GET', '/api/v1/salles/'.$code, null, $this->bearer($joueur));
            $reponses[] = $this->appeler('GET', '/api/v1/moi', null, $this->bearer($joueur));
        }
        $reponses[] = $this->appeler('POST', '/api/v1/salles', null, $this->bearer($bruno));

        // Then ni l'uuid d'Alice ni celui de Bruno n'apparait, ni dans un corps ni dans un en-tete
        foreach ($reponses as $reponse) {
            foreach ([$alice, $bruno] as $secret) {
                self::assertStringNotContainsString($secret, (string) $reponse->getContent());
                self::assertStringNotContainsString($secret, (string) $reponse->headers);
            }
            self::assertStringContainsString('no-store', (string) $reponse->headers->get('Cache-Control'));
        }
    }

    public function testLaCreationDeSallesEstPlafonneeParJoueur(): void
    {
        // Given un joueur qui cree 10 salles de suite
        $alice = $this->creerJoueur('Alice');
        for ($i = 1; $i <= 10; ++$i) {
            self::assertSame(201, $this->appeler('POST', '/api/v1/salles', null, $this->bearer($alice))->getStatusCode(), 'salle '.$i);
        }

        // When il en cree une 11e
        $onze = $this->appeler('POST', '/api/v1/salles', null, $this->bearer($alice));

        // Then 429 avec Retry-After ; un autre joueur n'est pas touche ; aucune salle de plus
        self::assertSame(429, $onze->getStatusCode());
        self::assertSame(['error' => ['message' => 'TROP_DE_REQUETES']], $this->json($onze));
        self::assertGreaterThanOrEqual(1, (int) $onze->headers->get('Retry-After'));
        self::assertSame(1, $this->compter('salle'));
        self::assertSame(201, $this->appeler('POST', '/api/v1/salles', null, $this->bearer($this->creerJoueur('Bruno')))->getStatusCode());
    }

    public function testDeviner30CodesInconnusBloqueLAdresseMaisPasLesEssaisReussis(): void
    {
        // Given Alice dans une salle, et Bruno qui devine
        $alice = $this->creerJoueur('Alice');
        $bruno = $this->creerJoueur('Bruno');
        $code = $this->code($this->json($this->appeler('POST', '/api/v1/salles', null, $this->bearer($alice))));

        // Then 30 essais rates passent (404), les essais reussis ne comptent pas, le 31e essai rate est refuse
        for ($i = 1; $i <= 30; ++$i) {
            self::assertSame(404, $this->appeler('POST', '/api/v1/salles/ZZZZZZ/rejoindre', null, $this->bearer($bruno))->getStatusCode(), 'essai '.$i);
        }
        $bloque = $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, $this->bearer($bruno));
        self::assertSame(429, $bloque->getStatusCode());
        self::assertSame(['error' => ['message' => 'TROP_DE_REQUETES']], $this->json($bloque));
        self::assertGreaterThanOrEqual(1, (int) $bloque->headers->get('Retry-After'));
        // ... mais lire sa salle reste possible
        self::assertSame(200, $this->appeler('GET', '/api/v1/salles/'.$code, null, $this->bearer($alice))->getStatusCode());
    }

    // ------------------------------------------------------------------ aides

    /** @return array{Authorization: string} */
    private function bearer(string $uuid): array
    {
        return ['Authorization' => 'Bearer '.$uuid];
    }

    private function creerJoueur(string $pseudo): string
    {
        $reponse = $this->appeler('POST', '/api/v1/joueurs', ['pseudo' => $pseudo]);
        self::assertSame(201, $reponse->getStatusCode());
        $id = $this->json($reponse)['id'];
        self::assertIsString($id);

        return $id;
    }

    /** @param array<string, mixed> $salle */
    private function code(array $salle): string
    {
        self::assertIsString($salle['code']);

        return $salle['code'];
    }

    /**
     * @param array<string, mixed> $moi
     *
     * @return array<string, mixed>
     */
    private function salleDe(array $moi): array
    {
        self::assertIsArray($moi['salleCourante']);

        /** @var array<string, mixed> $salle */
        $salle = $moi['salleCourante'];

        return $salle;
    }

    /**
     * @param array<string, mixed> $salle
     *
     * @return list<array<string, mixed>>
     */
    private function liste(array $salle): array
    {
        self::assertIsArray($salle['joueurs']);

        /** @var list<array<string, mixed>> $joueurs */
        $joueurs = $salle['joueurs'];

        return $joueurs;
    }

    /**
     * @param list<array<string, mixed>> $joueurs
     *
     * @return list<array<string, mixed>>
     */
    private function sansId(array $joueurs): array
    {
        return array_map(static function (array $joueur): array {
            self::assertIsString($joueur['id']);
            self::assertMatchesRegularExpression('/^[ABCDEFGHJKMNPQRSTUVWXYZ2-9]{8}$/D', $joueur['id']);
            unset($joueur['id']);

            return $joueur;
        }, $joueurs);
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

    private function compter(string $table): int
    {
        $total = $this->connexion()->fetchOne('SELECT count(*) FROM '.$table);
        self::assertIsNumeric($total);

        return (int) $total;
    }

    /** Nombre de lignes de membre portant ce pseudo d'origine : un joueur n'est jamais dans deux salles. */
    private function nombreDeSallesDe(string $pseudo): int
    {
        $total = $this->connexion()->fetchOne('SELECT count(*) FROM membre_salle WHERE pseudo = :pseudo', ['pseudo' => $pseudo]);
        self::assertIsNumeric($total);

        return (int) $total;
    }

    private function expirationJoueur(string $uuid): string
    {
        $valeur = $this->connexion()->fetchOne('SELECT expire_le FROM joueur WHERE id = :id', ['id' => $uuid]);
        self::assertIsString($valeur);

        return substr($valeur, 0, 19);
    }
}
