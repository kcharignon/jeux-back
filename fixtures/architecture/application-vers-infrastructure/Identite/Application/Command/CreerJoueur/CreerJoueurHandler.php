<?php

declare(strict_types=1);

namespace App\Identite\Application\Command\CreerJoueur;
use App\Identite\Infrastructure\Repository\JoueurPostgreSQLRepository;

final readonly class CreerJoueurHandler { public function __construct(private JoueurPostgreSQLRepository $r) {} }
