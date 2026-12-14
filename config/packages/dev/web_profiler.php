<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

return App::config([
    'web_profiler' => [
        'toolbar' => [
            'enabled' => true,
            'ajax_replace' => true,
        ],
    ],

    'framework' => [
        'profiler' => [
            'excluded_paths' => [
                '^/\.well-known/',
                '^/favicon\.ico$',
            ],
        ],
    ],
]);
