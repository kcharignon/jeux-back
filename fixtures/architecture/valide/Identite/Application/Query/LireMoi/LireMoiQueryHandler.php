<?php

declare(strict_types=1);

namespace App\Identite\Application\Query\LireMoi;
use App\Identite\Application\Loader\MoiLoader;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'query.bus')]
final readonly class LireMoiQueryHandler { public function __construct(private MoiLoader \$loader) {} }
