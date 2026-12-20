<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Bus;

use App\Shared\Infrastructure\Bus\MessengerCommandBus;
use App\Shared\Infrastructure\Bus\MessengerQueryBus;
use App\Tests\Shared\Fixture\CommandeEssai;
use App\Tests\Shared\Fixture\CommandeSansHandler;
use App\Tests\Shared\Fixture\ExempleException;
use App\Tests\Shared\Fixture\RequeteEssai;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Exception\NoHandlerForMessageException;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;

/** Le comportement des deux bus du projet autour de Messenger : resultat rendu, exception deballee. */
final class BusMessengerTest extends TestCase
{
    public function testLeBusDeCommandesRendLeResultatDuHandler(): void
    {
        // Given un bus dont le handler rend « ecrit »
        $bus = new MessengerCommandBus($this->messageBus(CommandeEssai::class, static fn (): string => 'ecrit'));

        // When on envoie la commande
        $resultat = $bus->dispatch(new CommandeEssai('ecrire'));

        // Then le resultat du handler est rendu, sans enveloppe
        self::assertSame('ecrit', $resultat);
    }

    public function testLeBusDeCommandesRendLExceptionMetierEtNonSonEnveloppe(): void
    {
        // Given un handler qui refuse par une exception metier
        $bus = new MessengerCommandBus($this->messageBus(CommandeEssai::class, static function (): never {
            throw ExempleException::pleine();
        }));

        // Then c'est l'exception metier elle-meme qui remonte (le controller n'a pas a deviner l'enveloppe)
        $this->expectException(ExempleException::class);
        $bus->dispatch(new CommandeEssai('echouer'));
    }

    public function testLeBusDeRequetesRendLaReponseEtDeballeLesExceptions(): void
    {
        // Given un bus de lecture
        $reponse = new MessengerQueryBus($this->messageBus(RequeteEssai::class, static fn (): string => 'lu'));
        $refus = new MessengerQueryBus($this->messageBus(RequeteEssai::class, static function (): never {
            throw ExempleException::pleine();
        }));

        // Then la reponse est rendue telle quelle, et une exception metier remonte deballee
        self::assertSame('lu', $reponse->ask(new RequeteEssai('lire')));
        $this->expectException(ExempleException::class);
        $refus->ask(new RequeteEssai('echouer'));
    }

    public function testUneCommandeSansHandlerEchoueAuLieuDEtreAvalee(): void
    {
        // Given un bus sans handler pour la commande
        $bus = new MessengerCommandBus($this->messageBus(CommandeEssai::class, static fn (): string => 'x'));

        // Then l'oubli d'un handler se voit tout de suite
        $this->expectException(NoHandlerForMessageException::class);
        $bus->dispatch(new CommandeSansHandler());
    }

    private function messageBus(string $classeMessage, callable $handler): MessageBus
    {
        return new MessageBus([new HandleMessageMiddleware(new HandlersLocator([$classeMessage => [$handler]]))]);
    }
}
