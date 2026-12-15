<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

return App::config([
    'doctrine_migrations' => [
        'enable_service_migrations' => true,

        'migrations_paths' => [
            'App\Migrations' => param('kernel.project_dir').'/src/Migrations',
        ],
    ],
]);
