<?php

declare(strict_types=1);

namespace App\Tests\Helper\Base;

use App\Shared\Infrastructure\Persistance\Colonne;
use Doctrine\DBAL\Connection;

/**
 * Une connexion PDO a part, hors de la transaction annulee des tests (DAMA) : un `NOTIFY` n'est livre qu'a la validation,
 * il doit donc partir d'une connexion qui valide tout de suite. Meme base que la connexion du noyau.
 */
final class ConnexionAutonome
{
    public static function ouvrir(Connection $modele): \PDO
    {
        $p = $modele->getParams();
        $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s', Colonne::texte($p['host'] ?? 'localhost'), Colonne::entier($p['port'] ?? 5432), Colonne::texte($p['dbname'] ?? ''));

        return new \PDO($dsn, Colonne::texte($p['user'] ?? ''), Colonne::texte($p['password'] ?? ''), [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
    }
}
