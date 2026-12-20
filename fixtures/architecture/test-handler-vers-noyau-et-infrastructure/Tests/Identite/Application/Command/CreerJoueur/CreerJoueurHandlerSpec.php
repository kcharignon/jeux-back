<?php

declare(strict_types=1);

namespace App\Tests\Identite\Application\Command\CreerJoueur;
use App\Identite\Infrastructure\Repository\JoueurPostgreSQLRepository;

final class CreerJoueurHandlerSpec { public function __construct(public JoueurPostgreSQLRepository $r) {} }
