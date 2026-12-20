<?php

declare(strict_types=1);

namespace App\Identite\Application\Command\CreerJoueur;
use App\Identite\Application\Loader\MoiLoader;

final readonly class CreerJoueurHandler { public function __construct(private MoiLoader $l) {} }
