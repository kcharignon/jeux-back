<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Realtime;

use App\Shared\Infrastructure\Persistance\Colonne;
use Doctrine\DBAL\Connection;
use Pdo\Pgsql;

/**
 * `LISTEN` sur une connexion DEDIEE (ADR 0011 point 3) : jamais celle des requetes, qui rend ses connexions a l'application.
 * On ne bloque pas : `recuperer()` fait un aller-retour (`SELECT 1`) puis vide la boite aux lettres de la connexion (timeout 0) ;
 * le serveur l'appelle plusieurs fois par seconde. Si la connexion tombe, elle est refaite et `reconnexions()` change : l'appelant
 * relit tout, car une notification a pu se perdre.
 */
final class NotificationsPostgreSQL
{
    private ?Pgsql $pdo = null;
    /** @var list<string> */
    private array $canaux = [];
    private int $reconnexions = 0;

    public function __construct(private readonly Connection $connexion)
    {
    }

    public function ecouter(string $canal): void
    {
        if (1 !== preg_match('/^[a-z_]{1,30}$/D', $canal)) {
            throw new \InvalidArgumentException('Nom de canal LISTEN invalide.');
        }
        $this->canaux[] = $canal;
        $this->ouvrir()->exec('LISTEN '.$canal);
    }

    /** @return list<string> les charges (`pg_notify(canal, charge)`) arrivees depuis le dernier appel, dans l'ordre */
    public function recuperer(): array
    {
        $charges = [];
        try {
            $pdo = $this->pdo ?? $this->rouvrir();
            // Un aller-retour : il decouvre une connexion coupee (PDO ne le dit pas quand il n'y a rien a lire) et fait arriver les notifications.
            $pdo->exec('SELECT 1');
            while (false !== ($notification = $pdo->getNotify(\PDO::FETCH_ASSOC, 0))) {
                $charges[] = Colonne::texte($notification['payload'] ?? '');
            }
        } catch (\PDOException) {
            $this->pdo = null;
            $this->rouvrir();
        }

        return $charges;
    }

    /** Augmente a chaque connexion refaite. */
    public function reconnexions(): int
    {
        return $this->reconnexions;
    }

    private function ouvrir(): Pgsql
    {
        $parametres = $this->connexion->getParams();
        $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s', Colonne::texte($parametres['host'] ?? 'localhost'), Colonne::entier($parametres['port'] ?? 5432), Colonne::texte($parametres['dbname'] ?? ''));
        $this->pdo = new Pgsql($dsn, Colonne::texte($parametres['user'] ?? ''), Colonne::texte($parametres['password'] ?? ''), [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);

        return $this->pdo;
    }

    private function rouvrir(): Pgsql
    {
        $pdo = $this->ouvrir();
        foreach ($this->canaux as $canal) {
            $pdo->exec('LISTEN '.$canal);
        }
        ++$this->reconnexions;

        return $pdo;
    }
}
