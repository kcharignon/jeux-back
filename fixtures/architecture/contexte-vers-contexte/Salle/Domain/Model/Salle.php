<?php

declare(strict_types=1);

namespace App\Salle\Domain\Model;
use App\Identite\Domain\Model\Joueur;

final class Salle { public function __construct(public Joueur $hote) {} }
