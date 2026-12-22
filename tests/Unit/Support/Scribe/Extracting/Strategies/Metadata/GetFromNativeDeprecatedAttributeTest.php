<?php

declare(strict_types=1);

use App\Support\Scribe\Extracting\Strategies\Metadata\GetFromNativeDeprecatedAttribute;
use Knuckles\Camel\Extraction\ExtractedEndpointData;
use Knuckles\Camel\Extraction\Metadata;
use Knuckles\Scribe\Tools\DocumentationConfig;

covers(GetFromNativeDeprecatedAttribute::class);

/**
 * @return array<mixed>|null
 */
function extractDeprecation(Closure $closure): ?array
{
    $endpointData = Mockery::mock(ExtractedEndpointData::class);
    $endpointData->method = new ReflectionFunction($closure);
    $endpointData->metadata = new Metadata(['description' => 'List users.']);

    return new GetFromNativeDeprecatedAttribute(new DocumentationConfig)($endpointData);
}

describe('Scribe | GetFromNativeDeprecatedAttribute', function (): void {
    it('marks the endpoint as deprecated and describes why', function (): void {
        expect(extractDeprecation(#[Deprecated(message: 'use v2', since: '1.5')] fn (): null => null))->toBe([
            'deprecated' => true,
            'description' => "**Deprecated since 1.5**: use v2\n\nList users.",
        ]);
    });

    it('omits the missing version and message', function (): void {
        expect(extractDeprecation(#[Deprecated] fn (): null => null))->toBe([
            'deprecated' => true,
            'description' => "**Deprecated**\n\nList users.",
        ]);
    });

    it('ignores endpoints without a method', function (): void {
        $endpointData = Mockery::mock(ExtractedEndpointData::class);
        $endpointData->method = null;

        expect(new GetFromNativeDeprecatedAttribute(new DocumentationConfig)($endpointData))->toBeNull();
    });

    it('ignores methods without the attribute', function (): void {
        expect(extractDeprecation(fn (): null => null))->toBeNull();
    });
});
