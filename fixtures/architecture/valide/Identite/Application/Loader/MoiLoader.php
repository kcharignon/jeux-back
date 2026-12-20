<?php

declare(strict_types=1);

namespace App\Identite\Application\Loader;
use App\Identite\Application\Query\LireMoi\MoiDTO;

interface MoiLoader { public function charger(string $id): ?MoiDTO; }
