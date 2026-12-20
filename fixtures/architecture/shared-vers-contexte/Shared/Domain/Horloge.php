<?php

declare(strict_types=1);

namespace App\Shared\Domain;
use App\Identite\Domain\Model\Joueur;

final class Horloge { public function __construct(public Joueur $j) {} }
