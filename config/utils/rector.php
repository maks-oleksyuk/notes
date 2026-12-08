<?php

declare(strict_types=1);

use Pest\Rector\Set\PestSetList;
use Rector\Caching\ValueObject\Storage\FileCacheStorage;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\ClassMethod\RemoveEmptyClassMethodRector;
use Rector\ValueObject\PhpVersion;
use RectorLaravel\Rector\Class_\RemoveModelPropertyFromFactoriesRector;
use RectorLaravel\Rector\Class_\UseForwardsCallsTraitRector;
use RectorLaravel\Rector\Empty_\EmptyToBlankAndFilledFuncRector;
use RectorLaravel\Rector\FuncCall\ArgumentFuncCallToMethodCallRector;
use RectorLaravel\Rector\FuncCall\RemoveDumpDataDeadCodeRector;
use RectorLaravel\Rector\MethodCall\ResponseHelperCallToJsonResponseRector;
use RectorLaravel\Rector\MethodCall\UseComponentPropertyWithinCommandsRector;
use RectorLaravel\Rector\MethodCall\WhereToWhereLikeRector;
use RectorLaravel\Rector\StaticCall\RouteActionCallableRector;
use RectorLaravel\Rector\StaticCall\StaticFacadeToServiceMethodCallRector;
use RectorLaravel\Set\LaravelSetList;

if (defined('ARTISAN_BINARY') || ! class_exists(RectorConfig::class)) {
    return;
}

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/../../app',
        __DIR__.'/../../bootstrap/app.php',
        __DIR__.'/../../bootstrap/providers.php',
        __DIR__.'/../../config',
        __DIR__.'/../../database',
        __DIR__.'/../../routes',
        __DIR__.'/../../tests',
    ])
    ->withPhpVersion(PhpVersion::PHP_86)
    ->withPhpSets(php86: true)
    ->withComposerBased(
        laravel: true,
    )
    ->withImportNames(
        importShortClasses: false,
    )
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        codingStyle: true,
        typeDeclarations: true,
        typeDeclarationDocblocks: true,
        privatization: true,
        // namedArgs: true,
        carbon: true,
        laravelCodeQuality: true,
        laravelCollection: true,
        laravelTypeDeclarations: true,
        laravelTesting: true,
    )
    ->withSets([
        LaravelSetList::LARAVEL_ARRAYACCESS_TO_METHOD_CALL,
        LaravelSetList::LARAVEL_ARRAY_STR_FUNCTION_TO_STATIC_CALL,
        // LaravelSetList::LARAVEL_CODE_QUALITY,
        // LaravelSetList::LARAVEL_COLLECTION,
        LaravelSetList::LARAVEL_CONTAINER_STRING_TO_FULLY_QUALIFIED_NAME,
        LaravelSetList::LARAVEL_ELOQUENT_MAGIC_METHOD_TO_QUERY_BUILDER,
        LaravelSetList::LARAVEL_FACADE_ALIASES_TO_FULL_NAMES,
        LaravelSetList::LARAVEL_FACTORIES,
        LaravelSetList::LARAVEL_IF_HELPERS,
        LaravelSetList::LARAVEL_LEGACY_FACTORIES_TO_CLASSES,
        LaravelSetList::LARAVEL_STATIC_TO_INJECTION,
        // LaravelSetList::LARAVEL_TESTING,
        // LaravelSetList::LARAVEL_TYPE_DECLARATIONS,
        PestSetList::CODING_STYLE,
    ])
    ->withConfiguredRule(RemoveDumpDataDeadCodeRector::class, [])
    ->withConfiguredRule(RouteActionCallableRector::class, [])
    ->withConfiguredRule(WhereToWhereLikeRector::class, [
        WhereToWhereLikeRector::USING_POSTGRES_DRIVER => true,
    ])
    ->withRules([
        RemoveModelPropertyFromFactoriesRector::class,
        ResponseHelperCallToJsonResponseRector::class,
        UseComponentPropertyWithinCommandsRector::class,
        UseForwardsCallsTraitRector::class,
        EmptyToBlankAndFilledFuncRector::class,
    ])
    ->withSkip([
        // The fixture tests a fully qualified docblock class name, which name importing would rewrite.
        __DIR__.'/../../tests/Fixtures/Scribe/FullyQualifiedModelResource.php',
        __DIR__.'/../../app/Helpers/Http/RequestHelper.php',
        ArgumentFuncCallToMethodCallRector::class => [
            // Service providers are a poor fit for constructor injection — keep facades.
            __DIR__.'/../../app/Providers/Filament',
            // Rule mistakes Filament's `$get(...)` closure argument for the `get()` route helper.
            __DIR__.'/../../app/Filament',
        ],
        StaticFacadeToServiceMethodCallRector::class => [
            // Service providers use boot()/register(), not constructor injection.
            __DIR__.'/../../app/Providers',
            // Filament components are built via static make(), not resolved from the container.
            __DIR__.'/../../app/Filament',
            // Application and Factory are not serializable — injecting them would break queue chunk jobs.
            __DIR__.'/../../app/Imports/Filament/SpreadsheetImporter.php',
            // Factories have a complex multi-param constructor; Hash:: is idiomatic in seeders/factories.
            __DIR__.'/../../database',
        ],
        RemoveEmptyClassMethodRector::class => [
            // Fixture methods exist only to carry attributes.
            __DIR__.'/../../tests/Fixtures',
        ],
    ])
    ->withParallel()
    ->withCache(
        __DIR__.'/../../var/cache/rector',
        FileCacheStorage::class,
    );
