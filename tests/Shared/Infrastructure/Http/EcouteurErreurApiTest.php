<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Http;

use App\Shared\Infrastructure\Http\EcouteurErreurApi;
use App\Tests\Shared\Fixture\JournalEspion;
use App\Tests\Shared\Fixture\ExempleException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class EcouteurErreurApiTest extends TestCase
{
    public function testUneExceptionMetiereRendSonCodeEtLeStatutDeCeCode(): void
    {
        // Given une salle pleine
        $exception = ExempleException::pleine();

        // When l'ecouteur traduit l'exception
        $reponse = $this->traduire($exception);

        // Then 409 et le code stable, au format {error:{message}}
        self::assertSame(409, $reponse?->getStatusCode());
        self::assertSame('{"error":{"message":"SALLE_PLEINE"}}', $reponse->getContent());
        self::assertSame('application/json', $reponse->headers->get('Content-Type'));
    }

    public function testUnCodeMetierAbsentDeLaListeDevientUneErreurInterneEtEstSignale(): void
    {
        // Given une exception metier dont le code n'est pas dans CodeErreur
        $journal = new JournalEspion();

        // When l'ecouteur la traduit
        $reponse = $this->traduire(ExempleException::codeInconnu(), '/api/v1/moi', $journal);

        // Then c'est une 500 sans detail, et le defaut est signale au journal
        self::assertSame(500, $reponse?->getStatusCode());
        self::assertSame('{"error":{"message":"ERREUR_INTERNE"}}', $reponse->getContent());
        self::assertSame('critical', $journal->niveaux[0] ?? null);
    }

    /**
     * @return iterable<string, array{\Throwable, int, string}>
     */
    public static function erreursHttp(): iterable
    {
        yield 'route inconnue' => [new NotFoundHttpException('No route'), 404, 'REQUETE_INVALIDE'];
        yield 'methode interdite' => [new MethodNotAllowedHttpException(['GET']), 405, 'REQUETE_INVALIDE'];
        yield 'corps illisible' => [new BadRequestHttpException('JSON'), 400, 'REQUETE_INVALIDE'];
        yield 'corps invalide selon le noyau (422)' => [new HttpException(422, 'Validation'), 400, 'REQUETE_INVALIDE'];
        yield 'type de corps inattendu (415)' => [new HttpException(415, 'Unsupported'), 400, 'REQUETE_INVALIDE'];
        yield 'non authentifie' => [new UnauthorizedHttpException('Bearer'), 401, 'NON_AUTHENTIFIE'];
        yield 'trop de requetes' => [new TooManyRequestsHttpException(30), 429, 'TROP_DE_REQUETES'];
        yield 'erreur serveur du noyau' => [new HttpException(503, 'Detail interne'), 503, 'ERREUR_INTERNE'];
    }

    #[DataProvider('erreursHttp')]
    public function testLesErreursHttpDuNoyauSontTraduitesEnCodes(\Throwable $exception, int $statut, string $code): void
    {
        // When l'ecouteur traduit une erreur HTTP du noyau
        $reponse = $this->traduire($exception);

        // Then statut et code sont ceux du contrat, jamais le texte du noyau
        self::assertSame($statut, $reponse?->getStatusCode());
        self::assertSame(sprintf('{"error":{"message":"%s"}}', $code), $reponse->getContent());
    }

    public function testLePlafondDeDebitGardeSonRetryAfter(): void
    {
        // When un plafond de debit est atteint (30 secondes a attendre)
        $reponse = $this->traduire(new TooManyRequestsHttpException(30));

        // Then l'en-tete Retry-After survit a la traduction
        self::assertSame('30', $reponse?->headers->get('Retry-After'));
    }

    public function testUneErreurInattendueNeRevelePasSaCauseMaisLaJournalise(): void
    {
        // Given une erreur de programmation dont le message contient une donnee de joueur
        $journal = new JournalEspion();

        // When l'ecouteur la traduit
        $reponse = $this->traduire(new \RuntimeException('Pseudo Lea deja pris en base'), '/api/v1/moi', $journal);

        // Then la reponse est neutre (500, aucun detail) et la cause va au journal
        self::assertSame(500, $reponse?->getStatusCode());
        self::assertSame('{"error":{"message":"ERREUR_INTERNE"}}', $reponse->getContent());
        self::assertStringNotContainsString('Lea', $reponse->getContent());
        self::assertSame('error', $journal->niveaux[0] ?? null);
    }

    public function testLesAdressesHorsApiNeSontPasTouchees(): void
    {
        // When une erreur survient hors de /api/
        $reponse = $this->traduire(new NotFoundHttpException('No route'), '/autre');

        // Then l'ecouteur ne pose aucune reponse
        self::assertNull($reponse);
    }

    private function traduire(\Throwable $exception, string $chemin = '/api/v1/moi', ?JournalEspion $journal = null): ?Response
    {
        $evenement = new ExceptionEvent(
            self::createStub(HttpKernelInterface::class),
            Request::create($chemin),
            HttpKernelInterface::MAIN_REQUEST,
            $exception,
        );
        (new EcouteurErreurApi($journal ?? new JournalEspion()))($evenement);

        return $evenement->getResponse();
    }
}
