<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

return App::config([
    'karser_recaptcha3' => [
        'site_key' => '%env(RECAPTCHA3_KEY)%',
        'secret_key' => '%env(RECAPTCHA3_SECRET)%',
        'score_threshold' => 0.5,
        'enabled' => '%env(bool:RECAPTCHA3_ENABLED)%',
    ],
]);
