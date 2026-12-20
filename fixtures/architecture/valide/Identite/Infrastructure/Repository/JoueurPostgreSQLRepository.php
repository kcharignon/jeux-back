<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Repository;
use App\Identite\Domain\Interface\JoueurRepository;
use App\Identite\Domain\Model\Joueur;
use Doctrine\DBAL\Connection;

final readonly class JoueurPostgreSQLRepository implements JoueurRepository { public function __construct(private Connection $db) {} public function trouver(string $id): ?Joueur { return null; } }
