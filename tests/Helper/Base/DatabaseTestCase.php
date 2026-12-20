<?php

declare(strict_types=1);

namespace App\Tests\Helper\Base;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Base des tests de persistance (tests/{Contexte}/OutputAdapter/, ADR 0008 point 3).
 *
 * - Le schema est cree une fois (make db-test-prepare / tests/bootstrap.php), jamais par test.
 * - Chaque test tourne dans une transaction annulee a sa fin (DAMA\DoctrineTestBundle).
 * - Un test CREE SES PROPRES DONNEES (builders) et n'asserte que sur elles : aucune fixture globale.
 */
abstract class DatabaseTestCase extends KernelTestCase
{
    protected function connexion(): Connection
    {
        /** @var Connection $connexion */
        $connexion = self::getContainer()->get('doctrine.dbal.default_connection');

        return $connexion;
    }

    /** Nombre de lignes d'une table (le nom vient du test, jamais d'une saisie). */
    protected function compter(string $table): int
    {
        $total = $this->connexion()->fetchOne('SELECT count(*) FROM '.$table);
        self::assertIsNumeric($total);

        return (int) $total;
    }

    protected function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get('doctrine.orm.entity_manager');
    }

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();
    }
}
