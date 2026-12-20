<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Repository;
use App\Tests\Helper\Builder\JoueurBuilder;

final class JoueurPostgreSQLRepository { public function __construct(public JoueurBuilder $b) {} }
