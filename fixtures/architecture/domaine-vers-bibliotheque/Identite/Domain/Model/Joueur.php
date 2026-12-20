<?php

declare(strict_types=1);

namespace App\Identite\Domain\Model;
use Symfony\Component\Uid\Uuid;

final class Joueur { public function __construct(public Uuid $id) {} }
