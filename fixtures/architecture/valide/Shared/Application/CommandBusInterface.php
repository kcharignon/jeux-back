<?php

declare(strict_types=1);

namespace App\Shared\Application;

interface CommandBusInterface { public function dispatch(object $command): void; }
