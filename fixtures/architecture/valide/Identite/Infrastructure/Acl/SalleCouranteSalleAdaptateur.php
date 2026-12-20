<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Acl;
use App\Salle\Application\Query\LireSalleCourante\LireSalleCouranteQuery;

final readonly class SalleCouranteSalleAdaptateur { public function lire(string $id): LireSalleCouranteQuery { return new LireSalleCouranteQuery($id); } }
