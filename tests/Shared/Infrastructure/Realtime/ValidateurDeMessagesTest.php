<?php

declare(strict_types=1);

namespace App\Tests\Shared\Infrastructure\Realtime;

use App\Shared\Infrastructure\Realtime\MessageRefuse;
use App\Shared\Infrastructure\Realtime\ValidateurDeMessages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Le videur du serveur : rien n'atteint un handler sans avoir passe le schema de son type (le contrat de docs/realtime/). */
final class ValidateurDeMessagesTest extends TestCase
{
    private ValidateurDeMessages $validateur;

    protected function setUp(): void
    {
        $this->validateur = new ValidateurDeMessages(__DIR__.'/../../../../docs/realtime/schemas');
    }

    public function testUnHelloValideDevientUnMessage(): void
    {
        // When on lit un hello
        $message = $this->validateur->lire('{"v":1,"type":"hello","payload":{"ticket":"'.str_repeat('a', 43).'"}}');

        // Then le type et le payload sont ceux du client, sans id
        self::assertSame('hello', $message->type);
        self::assertSame(['ticket' => str_repeat('a', 43)], $message->payload);
        self::assertNull($message->id);
    }

    public function testUnRoomJoinPorteSonIdEtSonSeq(): void
    {
        $message = $this->validateur->lire('{"v":1,"type":"room.join","id":"c1","payload":{"code":"K7M2QX","seq":3}}');

        self::assertSame('c1', $message->id);
        self::assertSame(['code' => 'K7M2QX', 'seq' => 3], $message->payload);
    }

    /** @return iterable<string, array{string, string}> */
    public static function refus(): iterable
    {
        yield 'pas du JSON' => ['pas du json', 'REQUETE_INVALIDE'];
        yield 'un tableau' => ['[1,2]', 'REQUETE_INVALIDE'];
        yield 'un nombre' => ['42', 'REQUETE_INVALIDE'];
        yield 'sans type' => ['{"v":1,"payload":{}}', 'REQUETE_INVALIDE'];
        yield 'type pas une chaine' => ['{"v":1,"type":3,"payload":{}}', 'REQUETE_INVALIDE'];
        yield 'sans version' => ['{"type":"ping","id":"p1","payload":{}}', 'REQUETE_INVALIDE'];
        yield 'version pas un entier' => ['{"v":"1","type":"ping","id":"p1","payload":{}}', 'REQUETE_INVALIDE'];
        yield 'autre version' => ['{"v":2,"type":"ping","id":"p1","payload":{}}', 'VERSION_NON_SUPPORTEE'];
        yield 'type inconnu' => ['{"v":1,"type":"jeu.triche","id":"x","payload":{}}', 'REQUETE_INVALIDE'];
        yield 'type du serveur envoye par le client' => ['{"v":1,"type":"welcome","payload":{"version":1,"heureServeur":"2026-12-20T12:00:00Z","pingSecondes":25,"silenceMaxSecondes":60}}', 'REQUETE_INVALIDE'];
        yield 'chemin hors du dossier' => ['{"v":1,"type":"../commun","payload":{}}', 'REQUETE_INVALIDE'];
        yield 'code de salle en minuscules' => ['{"v":1,"type":"room.join","id":"c1","payload":{"code":"k7m2qx"}}', 'REQUETE_INVALIDE'];
        yield 'champ en trop' => ['{"v":1,"type":"room.join","id":"c1","payload":{"code":"K7M2QX","joueur":"x"}}', 'REQUETE_INVALIDE'];
        yield 'sans id obligatoire' => ['{"v":1,"type":"room.join","payload":{"code":"K7M2QX"}}', 'REQUETE_INVALIDE'];
        yield 'trop profond' => [str_repeat('[', 40).str_repeat(']', 40), 'REQUETE_INVALIDE'];
    }

    #[DataProvider('refus')]
    public function testUnMessageHorsContratEstRefuse(string $texte, string $attendu): void
    {
        try {
            $this->validateur->lire($texte);
            self::fail('Le message aurait du etre refuse.');
        } catch (MessageRefuse $refus) {
            self::assertSame($attendu, $refus->erreur);
        }
    }

    public function testLIdDuMessageRefuseEstRendu(): void
    {
        // Given un room.join sans code, mais avec un id valide
        try {
            $this->validateur->lire('{"v":1,"type":"room.join","id":"c9","payload":{}}');
            self::fail('Le message aurait du etre refuse.');
        } catch (MessageRefuse $refus) {
            // Then le refus porte l'id, pour que le client sache quelle intention est refusee
            self::assertSame('c9', $refus->id);
        }
    }

    public function testUnIdMalFormeNEstPasRepete(): void
    {
        try {
            $this->validateur->lire('{"v":1,"type":"room.join","id":"a b<>","payload":{}}');
            self::fail('Le message aurait du etre refuse.');
        } catch (MessageRefuse $refus) {
            self::assertNull($refus->id);
        }
    }
}
