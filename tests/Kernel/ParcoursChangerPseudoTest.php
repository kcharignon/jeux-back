<?php

declare(strict_types=1);

namespace App\Tests\Kernel;

use App\Tests\Helper\Base\ApiTestCase;
use Doctrine\DBAL\Connection;

/**
 * Bout en bout : changer de pseudo, avec ou sans salle, vrai noyau, vraie securite, vrais bus (dont la transaction
 * unique qui rend le changement « tout ou rien » entre `Identite` et `Salle`), vraie base.
 */
final class ParcoursChangerPseudoTest extends ApiTestCase
{
    public function testUnJoueurSansSalleChangeDePseudo(): void
    {
        // Given Alice, qui n'est dans aucune salle
        $alice = $this->creerJoueur('Alice');

        // When elle change de pseudo
        $reponse = $this->appeler('PUT', '/api/v1/moi/pseudo', ['pseudo' => '  Alice la boss '], $this->bearer($alice));

        // Then 200 avec le joueur a jour, et /moi le confirme
        self::assertSame(200, $reponse->getStatusCode());
        self::assertSame(['pseudo' => 'Alice la boss', 'salleCourante' => null], $this->json($reponse));
        self::assertSame('Alice la boss', $this->json($this->appeler('GET', '/api/v1/moi', null, $this->bearer($alice)))['pseudo']);
        self::assertTrue($reponse->headers->hasCacheControlDirective('no-store'));
    }

    public function testUnMembreChangeDePseudoDansSaSalleSansPerdreSaPlace(): void
    {
        // Given Alice (hote) et Bruno dans une salle
        $alice = $this->creerJoueur('Alice');
        $bruno = $this->creerJoueur('Bruno');
        $code = $this->creerSalleEtRejoindre($alice, $bruno);

        // When Bruno change de pseudo
        $reponse = $this->appeler('PUT', '/api/v1/moi/pseudo', ['pseudo' => 'Bruno le grand'], $this->bearer($bruno));

        // Then la reponse porte sa salle a jour : meme place, meme rang, « moi » toujours lui
        self::assertSame(200, $reponse->getStatusCode());
        $moi = $this->json($reponse);
        self::assertSame('Bruno le grand', $moi['pseudo']);
        self::assertSame(
            [['pseudo' => 'Alice', 'estHote' => true, 'estMoi' => false], ['pseudo' => 'Bruno le grand', 'estHote' => false, 'estMoi' => true]],
            $this->sansId($this->joueursDe($moi['salleCourante'])),
        );

        // Et son identifiant public n'a pas bouge, le journal de la salle compte ses trois evenements (Alice arrive, Bruno arrive, Bruno se renomme)
        $avant = $this->json($this->appeler('GET', '/api/v1/salles/'.$code, null, $this->bearer($alice)));
        self::assertSame(3, $avant['seq']);
        self::assertIsArray($moi['salleCourante']);
        self::assertSame(3, $moi['salleCourante']['seq']);
        $ids = array_column($this->joueursDe($avant), 'id');
        self::assertCount(2, $ids);
        self::assertNotSame($ids[0], $ids[1]);

        // Et Alice le voit aussi en relisant la salle
        $vueAlice = $this->json($this->appeler('GET', '/api/v1/salles/'.$code, null, $this->bearer($alice)));
        self::assertSame(['Alice', 'Bruno le grand'], array_column($this->joueursDe($vueAlice), 'pseudo'));

        // Et un « rafraichissement » de Bruno (rejoindre, avec un autre pseudo) lui laisse le pseudo qu'il s'est donne
        $retour = $this->json($this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', ['pseudo' => 'Zoe'], $this->bearer($bruno)));
        self::assertSame(['Alice', 'Bruno le grand'], array_column($this->joueursDe($retour), 'pseudo'));
    }

    public function testUnPseudoDejaPrisDansLaSalleEstRefuseEtRienNeChangeNullePart(): void
    {
        // Given Alice et Bruno dans une salle
        $alice = $this->creerJoueur('Alice');
        $bruno = $this->creerJoueur('Bruno');
        $code = $this->creerSalleEtRejoindre($alice, $bruno);

        // When Bruno veut s'appeler « ALICE » (meme cle que « Alice »)
        $reponse = $this->appeler('PUT', '/api/v1/moi/pseudo', ['pseudo' => 'ALICE'], $this->bearer($bruno));

        // Then 409, et ni son identite ni sa salle n'ont bouge (tout ou rien)
        self::assertSame(409, $reponse->getStatusCode());
        self::assertSame(['error' => ['message' => 'PSEUDO_DEJA_PRIS']], $this->json($reponse));
        self::assertSame('Bruno', $this->pseudoStocke($bruno));
        self::assertSame(['Alice', 'Bruno'], array_column($this->joueursDe($this->json($this->appeler('GET', '/api/v1/salles/'.$code, null, $this->bearer($alice)))), 'pseudo'));
    }

    public function testChangerLaCasseDeSonProprePseudoEstPermis(): void
    {
        $alice = $this->creerJoueur('Alice');
        $bruno = $this->creerJoueur('Bruno');
        $this->creerSalleEtRejoindre($alice, $bruno);

        $reponse = $this->appeler('PUT', '/api/v1/moi/pseudo', ['pseudo' => 'BRUNO'], $this->bearer($bruno));

        self::assertSame(200, $reponse->getStatusCode());
        self::assertSame('BRUNO', $this->json($reponse)['pseudo']);
    }

    public function testLePseudoLiberePeutEtreRepris(): void
    {
        // Given Alice et Bruno ; Bruno devient « Brutus »
        $alice = $this->creerJoueur('Alice');
        $bruno = $this->creerJoueur('Bruno');
        $code = $this->creerSalleEtRejoindre($alice, $bruno);
        self::assertSame(200, $this->appeler('PUT', '/api/v1/moi/pseudo', ['pseudo' => 'Brutus'], $this->bearer($bruno))->getStatusCode());

        // When Alice veut s'appeler « Bruno », libre depuis
        $reponse = $this->appeler('PUT', '/api/v1/moi/pseudo', ['pseudo' => 'Bruno'], $this->bearer($alice));

        // Then c'est accepte, et elle reste hote, en premiere place
        self::assertSame(200, $reponse->getStatusCode());
        self::assertSame(
            [['pseudo' => 'Bruno', 'estHote' => true, 'estMoi' => true], ['pseudo' => 'Brutus', 'estHote' => false, 'estMoi' => false]],
            $this->sansId($this->joueursDe($this->json($reponse)['salleCourante'])),
        );
        self::assertNotSame('', $code);
    }

    public function testLeNouveauPseudoServiraPourLaProchaineSalle(): void
    {
        // Given Alice qui change de pseudo avant de creer une salle
        $alice = $this->creerJoueur('Alice');
        self::assertSame(200, $this->appeler('PUT', '/api/v1/moi/pseudo', ['pseudo' => 'Alice 2'], $this->bearer($alice))->getStatusCode());

        // When elle cree une salle sans rien preciser
        $salle = $this->json($this->appeler('POST', '/api/v1/salles', null, $this->bearer($alice)));

        // Then elle y porte son nouveau pseudo
        self::assertSame(['Alice 2'], array_column($this->joueursDe($salle), 'pseudo'));
    }

    /**
     * @param array<string, mixed>|null $corps
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('refus')]
    public function testLesRefusRendentLeBonStatutEtLeBonCode(?array $corps, int $statut, string $codeErreur): void
    {
        $alice = $this->creerJoueur('Alice');

        $reponse = $this->appeler('PUT', '/api/v1/moi/pseudo', $corps, $this->bearer($alice));

        self::assertSame($statut, $reponse->getStatusCode());
        self::assertSame(['error' => ['message' => $codeErreur]], $this->json($reponse));
        self::assertSame('Alice', $this->pseudoStocke($alice));
    }

    /** @return iterable<string, array{array<string, mixed>|null, int, string}> */
    public static function refus(): iterable
    {
        yield 'pseudo trop court' => [['pseudo' => 'a'], 422, 'PSEUDO_INVALIDE'];
        yield 'pseudo trop long' => [['pseudo' => str_repeat('a', 21)], 422, 'PSEUDO_INVALIDE'];
        yield 'pseudo invisible' => [['pseudo' => "Le\u{200B}a"], 422, 'PSEUDO_INVALIDE'];
        yield 'pseudo absent' => [[], 400, 'REQUETE_INVALIDE'];
        yield 'pseudo pas du texte' => [['pseudo' => 42], 400, 'REQUETE_INVALIDE'];
    }

    public function testSansJetonOuAvecUnJetonInconnuOnEstNonAuthentifie(): void
    {
        $inconnu = '01900000-0000-7000-8000-000000000000';

        foreach ([[], $this->bearer($inconnu)] as $entetes) {
            $reponse = $this->appeler('PUT', '/api/v1/moi/pseudo', ['pseudo' => 'Intrus'], $entetes);

            self::assertSame(401, $reponse->getStatusCode());
            self::assertSame(['error' => ['message' => 'NON_AUTHENTIFIE']], $this->json($reponse));
        }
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

    /** Alice cree une salle, Bruno la rejoint : rend le code. */
    private function creerSalleEtRejoindre(string $hote, string $invite): string
    {
        $code = $this->json($this->appeler('POST', '/api/v1/salles', null, $this->bearer($hote)))['code'];
        self::assertIsString($code);
        self::assertSame(200, $this->appeler('POST', '/api/v1/salles/'.$code.'/rejoindre', null, $this->bearer($invite))->getStatusCode());

        return $code;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function joueursDe(mixed $salle): array
    {
        self::assertIsArray($salle);
        self::assertIsArray($salle['joueurs']);

        /** @var list<array<string, mixed>> $joueurs */
        $joueurs = $salle['joueurs'];

        return $joueurs;
    }

    /**
     * Chaque membre porte un identifiant public de 8 caracteres (ADR 0011), tire au hasard : on le verifie puis on l'ecarte.
     *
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

    private function pseudoStocke(string $uuid): string
    {
        $connexion = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connexion);
        $pseudo = $connexion->fetchOne('SELECT pseudo FROM joueur WHERE id = :id', ['id' => $uuid]);
        self::assertIsString($pseudo);

        return $pseudo;
    }
}
