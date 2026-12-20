<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Http\Api\LireMoi;
use App\Identite\Domain\Model\Joueur;

final readonly class LireMoiApiController { public function __construct(private Joueur $j) {} }
