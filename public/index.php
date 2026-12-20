<?php

use App\Kernel;

require_once dirname(__DIR__).'/vendor/autoload_runtime.php';

return static function (array $context) {
    $environnement = $context['APP_ENV'];
    if (!is_string($environnement)) {
        throw new LogicException('APP_ENV doit etre une chaine.');
    }

    return new Kernel($environnement, (bool) $context['APP_DEBUG']);
};
