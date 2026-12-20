<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Repository;
use App\Salle\Application\Query\LireSalleCourante\LireSalleCouranteQuery;

final class JoueurPostgreSQLRepository { public function __construct(public LireSalleCouranteQuery $q) {} }
