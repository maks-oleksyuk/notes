<?php

declare(strict_types=1);

use App\Exceptions\ApiExceptionHandler;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Auth\SocialController;
use App\Imports\UserImporter;
use App\Models\User;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Foundation\Testing\WithCachedConfig;
use Illuminate\Foundation\Testing\WithCachedRoutes;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\ApiV1TestCase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()
    ->extend(TestCase::class)
    ->use(LazilyRefreshDatabase::class)
    ->use(WithCachedConfig::class)
    ->use(WithCachedRoutes::class)
    ->beforeEach(function (): void {
        Http::fake(['https://api.pwnedpasswords.com/*' => Http::response('')]);
        Http::preventStrayRequests();
        Mail::fake();
    })
    ->in(
        'Feature/Filament',
        'Feature/Http/Controllers/Auth/',
        'Feature/Http/Middleware/',
        'Feature/Http/Requests/',
        'Feature/Pages',
        'Feature/AllRouteTest.php',
        'Unit',
    );

// https://github.com/pestphp/pest/issues/1303
pest()
    ->extend(ApiV1TestCase::class)
    ->use(LazilyRefreshDatabase::class)
    ->use(WithCachedConfig::class)
    ->use(WithCachedRoutes::class)
    ->beforeEach(function (): void {
        Http::fake(['https://api.pwnedpasswords.com/*' => Http::response('')]);
        Http::preventStrayRequests();
        Mail::fake();
    })
    ->in('Feature/Http/Controllers/Api/V1');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', fn () => $this->toBe(1));

arch()->preset()->security();
arch()->preset()->laravel()->ignoring([
    AuthController::class,
    ApiExceptionHandler::class,
    SocialController::class,
]);
arch()->preset()->php();

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Assert that the response contains API version headers.
 *
 * @param  TestResponse<Response>  $response
 * @return TestResponse<Response>
 */
function assertApiVersionHeaders(
    TestResponse $response,
    string $status = 'active',
): TestResponse {
    return $response->assertHeaderContains('x-api-version-status', $status);
}

/**
 * Persist a Filament import record owned by a fresh user.
 *
 * @param  array<model-property<Import>, mixed>  $attributes
 */
function createImport(array $attributes = []): Import
{
    $import = new Import;
    $import->forceFill([
        'file_name' => 'users.xlsx',
        'file_path' => 'imports/users.xlsx',
        'importer' => UserImporter::class,
        'user_id' => User::factory()->create()->getKey(),
        'total_rows' => 0,
        ...$attributes,
    ])->save();

    return $import;
}

/**
 * Data of the single notification sent to the import owner.
 *
 * @return array<string, mixed>
 */
function importNotification(Import $import): array
{
    /** @var array<string, mixed> */
    return $import->user->notifications()->sole()->getAttribute('data');
}
