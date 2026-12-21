<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

return App::config([
    'doctrine' => [
        'orm' => [
            'entity_managers' => [
                'default' => [
                    'query_cache_driver' => [
                        'pool' => 'doctrine.system_cache_pool',
                    ],
                    'result_cache_driver' => [
                        'pool' => 'doctrine.result_cache_pool',
                    ],
                ],
            ],
        ],
    ],

    'cache' => [
        'pools' => [
            'doctrine.result_cache_pool' => null,
            'doctrine.system_cache_pool' => [
                'adapter' => 'cache.system',
            ],
        ],
    ],
]);
