<?php

declare(strict_types=1);

namespace Symfony\Component\Routing\Loader\Configurator;

return Routes::config([
    '_security' => [
        'resource' => 'security.route_loader',
        'type' => 'service',
    ],
]);
