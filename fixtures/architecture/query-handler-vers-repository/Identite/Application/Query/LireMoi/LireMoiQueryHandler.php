<?php

declare(strict_types=1);

namespace App\Identite\Application\Query\LireMoi;
use App\Identite\Domain\Interface\JoueurRepository;

final readonly class LireMoiQueryHandler { public function __construct(private JoueurRepository $r) {} }
