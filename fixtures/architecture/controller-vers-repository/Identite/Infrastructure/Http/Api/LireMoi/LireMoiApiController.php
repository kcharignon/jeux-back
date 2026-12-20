<?php

declare(strict_types=1);

namespace App\Identite\Infrastructure\Http\Api\LireMoi;
use App\Identite\Domain\Interface\JoueurRepository;

final readonly class LireMoiApiController { public function __construct(private JoueurRepository $r) {} }
