<?php

declare(strict_types=1);

namespace App\Tests\Helper\Base;

/**
 * Prouve que DatabaseTestCase isole les tests : ce qu'un test ecrit disparait avec lui.
 * Les deux tests se suivent (ordre de declaration) ; le second ne passe que si le premier a ete annule.
 */
final class DatabaseTestCaseTest extends DatabaseTestCase
{
    public function testLeTestTourneDansUneTransaction(): void
    {
        // Given une connexion de test
        $connexion = $this->connexion();

        // When on cree une table et on y ecrit (PostgreSQL annule aussi le DDL)
        $connexion->executeStatement('CREATE TABLE essai_isolation (id INT PRIMARY KEY)');
        $connexion->executeStatement('INSERT INTO essai_isolation (id) VALUES (1)');

        // Then la donnee est visible dans ce test, et tout se passe dans UNE transaction
        // (now() rend le debut de la transaction : identique tant qu'elle dure)
        self::assertSame($connexion->fetchOne('SELECT now()'), $connexion->fetchOne('SELECT now()'));
        self::assertSame(1, $connexion->fetchOne('SELECT COUNT(*) FROM essai_isolation'));
    }

    public function testRienNePersisteApresUnTest(): void
    {
        // Given le test precedent qui a cree une table et une ligne
        // When on cherche la table
        $table = $this->connexion()->fetchOne("SELECT to_regclass('public.essai_isolation')");

        // Then elle n'existe pas : la transaction a ete annulee
        self::assertNull($table);
    }

    public function testLeNoyauEtLEntityManagerSontDisponibles(): void
    {
        // Given un test de persistance
        // When on demande l'EntityManager
        $em = $this->entityManager();

        // Then il est branche sur la base de test jetable (suffixe _test)
        self::assertMatchesRegularExpression('/_test\d*$/', (string) $em->getConnection()->getDatabase());
    }
}
