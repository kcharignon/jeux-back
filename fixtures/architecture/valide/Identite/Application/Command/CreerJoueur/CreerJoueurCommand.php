<?php

declare(strict_types=1);

namespace App\Identite\Application\Command\CreerJoueur;

final readonly class CreerJoueurCommand { public function __construct(public string $pseudo) {} }
