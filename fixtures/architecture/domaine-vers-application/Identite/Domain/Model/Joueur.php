<?php

declare(strict_types=1);

namespace App\Identite\Domain\Model;
use App\Identite\Application\Command\CreerJoueur\CreerJoueurCommand;

final class Joueur { public function __construct(public CreerJoueurCommand $c) {} }
