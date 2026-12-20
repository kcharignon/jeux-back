<?php

declare(strict_types=1);

namespace App\Shared\Application\Realtime;

/** Codes de fermeture du protocole (docs/realtime/protocole.md). 1001, 1009 et 1011 sont ceux de la norme WebSocket. */
enum CodeFermeture: int
{
    case ArretDuServeur = 1001;
    case ErreurInterne = 1011;
    case TicketInvalide = 4001;
    case VersionNonSupportee = 4002;
    case TropDeConnexions = 4003;
    case HelloAttendu = 4004;
    case MessageInvalide = 4005;
    case TropDeRequetes = 4006;
    case Silence = 4008;

    public function raison(): string
    {
        return match ($this) {
            self::ArretDuServeur => 'ARRET_DU_SERVEUR',
            self::ErreurInterne => 'ERREUR_INTERNE',
            self::TicketInvalide => 'TICKET_INVALIDE',
            self::VersionNonSupportee => 'VERSION_NON_SUPPORTEE',
            self::TropDeConnexions => 'TROP_DE_CONNEXIONS',
            self::HelloAttendu => 'HELLO_ATTENDU',
            self::MessageInvalide => 'MESSAGE_INVALIDE',
            self::TropDeRequetes => 'TROP_DE_REQUETES',
            self::Silence => 'SILENCE',
        };
    }
}
