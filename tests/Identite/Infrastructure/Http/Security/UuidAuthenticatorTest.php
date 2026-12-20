<?php

declare(strict_types=1);

namespace App\Tests\Identite\Infrastructure\Http\Security;

use App\Identite\Application\Command\ProlongerJoueur\ProlongerJoueurCommand;
use App\Identite\Application\Query\AuthentifierJoueur\AuthentifierJoueurQuery;
use App\Identite\Application\Query\AuthentifierJoueur\JoueurAuthentifieDTO;
use App\Identite\Infrastructure\Http\Security\JoueurAuthentifie;
use App\Identite\Infrastructure\Http\Security\UuidAuthenticator;
use App\Tests\Helper\Bus\SpyCommandBus;
use App\Tests\Helper\Bus\StubQueryBus;
use App\Tests\Helper\Uuid\ControlledUuidGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

final class UuidAuthenticatorTest extends TestCase
{
    private SpyCommandBus $commandes;
    private StubQueryBus $requetes;
    private UuidAuthenticator $authentificateur;

    protected function setUp(): void
    {
        $this->commandes = new SpyCommandBus();
        $this->requetes = new StubQueryBus();
        $this->authentificateur = new UuidAuthenticator($this->requetes, $this->commandes);
    }

    public function testToutesLesRequetesDeLApiPassentParLAuthentification(): void
    {
        self::assertTrue($this->authentificateur->supports(new Request()));
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function entetesRefuses(): iterable
    {
        yield 'sans en-tete' => [null];
        yield 'vide' => [''];
        yield 'autre schema' => ['Basic 018f0000-0000-7000-8000-000000000001'];
        yield 'bearer en minuscules' => ['bearer 018f0000-0000-7000-8000-000000000001'];
        yield 'pas un uuid' => ['Bearer pas-un-uuid'];
        yield 'uuid suivi d\'autre chose' => ['Bearer 018f0000-0000-7000-8000-000000000001 x'];
        yield 'uuid precede d\'un espace' => ['Bearer  018f0000-0000-7000-8000-000000000001'];
        yield 'deux uuid' => ['Bearer 018f0000-0000-7000-8000-000000000001,018f0000-0000-7000-8000-000000000002'];
        yield 'uuid suivi d\'un retour a la ligne' => ["Bearer 018f0000-0000-7000-8000-000000000001\n"];
    }

    #[DataProvider('entetesRefuses')]
    public function testUnEnteteMalFormeEstRefuseAvantToutAccesALaBase(?string $entete): void
    {
        // Given une requete avec un en-tete Authorization de travers
        $requete = new Request();
        if (null !== $entete) {
            $requete->headers->set('Authorization', $entete);
        }

        // When / Then l'authentification echoue, sans avoir pose la moindre requete
        try {
            $this->authentificateur->authenticate($requete);
            self::fail('AuthenticationException attendue.');
        } catch (AuthenticationException) {
            self::assertSame([], $this->requetes->requetes());
        }
    }

    public function testUnUuidEnMajusculesEstRamenePetitesLettres(): void
    {
        // Given un uuid ecrit en majuscules
        $requete = new Request();
        $requete->headers->set('Authorization', 'Bearer 018F0000-0000-7000-8000-00000000000A');

        // When on prepare le passeport
        $badge = $this->authentificateur->authenticate($requete)->getBadge(UserBadge::class);

        // Then l'identifiant du badge est en minuscules
        self::assertInstanceOf(UserBadge::class, $badge);
        self::assertSame('018f0000-0000-7000-8000-00000000000a', $badge->getUserIdentifier());
    }

    public function testUnJoueurConnuEstChargeSansProlongationQuandIlLuiResteDeLaVie(): void
    {
        // Given un joueur connu qui n'a pas besoin d'etre prolonge
        $id = ControlledUuidGenerator::identifiant(1);
        $this->requetes->repondre(AuthentifierJoueurQuery::class, new JoueurAuthentifieDTO($id, 'Léa', false));

        // When le badge charge l'utilisateur
        $utilisateur = $this->utilisateurPour($id);

        // Then il porte l'uuid et le pseudo, et aucune commande n'est envoyee
        self::assertInstanceOf(JoueurAuthentifie::class, $utilisateur);
        self::assertSame($id, $utilisateur->id());
        self::assertSame('Léa', $utilisateur->pseudo());
        self::assertSame([], $this->commandes->commandes());
    }

    public function testUnJoueurPresDeSaFinEstProlongeParUneCommande(): void
    {
        // Given un joueur connu a prolonger
        $id = ControlledUuidGenerator::identifiant(1);
        $this->requetes->repondre(AuthentifierJoueurQuery::class, new JoueurAuthentifieDTO($id, 'Léa', true));

        // When le badge charge l'utilisateur
        $this->utilisateurPour($id);

        // Then la prolongation est demandee, une fois
        self::assertEquals([new ProlongerJoueurCommand($id)], $this->commandes->commandes());
    }

    public function testUnInconnuOuUnExpireEstUnUtilisateurIntrouvable(): void
    {
        // Given une requete qui ne rend personne
        $id = ControlledUuidGenerator::identifiant(1);
        $this->requetes->repondre(AuthentifierJoueurQuery::class, null);

        // Then le chargement echoue en utilisateur introuvable
        $this->expectException(UserNotFoundException::class);
        $this->utilisateurPour($id);
    }

    public function testEchecEtPointDEntreeRendentLaMemeReponse401(): void
    {
        // When l'authentification echoue, ou que la securite demande de s'authentifier
        $echec = $this->authentificateur->onAuthenticationFailure(new Request(), new AuthenticationException());
        $entree = $this->authentificateur->start(new Request());

        // Then 401 NON_AUTHENTIFIE avec WWW-Authenticate, strictement identiques
        foreach ([$echec, $entree] as $reponse) {
            self::assertSame(401, $reponse->getStatusCode());
            self::assertSame('{"error":{"message":"NON_AUTHENTIFIE"}}', $reponse->getContent());
            self::assertSame('Bearer', $reponse->headers->get('WWW-Authenticate'));
        }
    }

    public function testUneAuthentificationReussieLaisseLaRequeteContinuer(): void
    {
        $jeton = self::createStub(TokenInterface::class);

        self::assertNotInstanceOf(Response::class, $this->authentificateur->onAuthenticationSuccess(new Request(), $jeton, 'api'));
    }

    private function utilisateurPour(string $uuid): object
    {
        $requete = new Request();
        $requete->headers->set('Authorization', 'Bearer '.$uuid);
        $badge = $this->authentificateur->authenticate($requete)->getBadge(UserBadge::class);
        self::assertInstanceOf(UserBadge::class, $badge);

        return $badge->getUser();
    }
}
