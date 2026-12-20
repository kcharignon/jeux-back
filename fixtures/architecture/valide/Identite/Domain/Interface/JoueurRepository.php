<?php

declare(strict_types=1);

namespace App\Identite\Domain\Interface;
use App\Identite\Domain\Model\Joueur;

interface JoueurRepository { public function trouver(string $id): ?Joueur; }
