<?php

declare(strict_types=1);

use App\Support\Scribe\Writing\OpenApiSpecGenerators\ScalarOpenApiGenerator;
use Illuminate\Support\Collection;
use Knuckles\Camel\Extraction\Metadata;
use Knuckles\Camel\Output\OutputEndpointData;
use Knuckles\Scribe\Tools\DocumentationConfig;
use Symfony\Component\HttpFoundation\Request;

covers(ScalarOpenApiGenerator::class);

beforeEach(function (): void {
    $this->generator = new ScalarOpenApiGenerator(new DocumentationConfig);
});

describe('Scribe | ScalarOpenApiGenerator', function (): void {
    it('calls parent constructor and initializes base properties', function (): void {
        $reflection = new ReflectionClass($this->generator);
        $parentClass = $reflection->getParentClass();
        expect($parentClass)->not()->toBeFalse();
        assert($parentClass !== false);

        $property = $parentClass->getProperty('config');

        $value = $property->getValue($this->generator);
        expect($value)->toBeInstanceOf(DocumentationConfig::class);
    });

    it('nests subgroup tags under the group tag', function (): void {
        $endpoint1 = new OutputEndpointData([
            'uri' => '/auth',
            'httpMethods' => [Request::METHOD_GET],
            'metadata' => new Metadata([
                'groupName' => 'Users',
                'subgroup' => 'Authentication',
                'subgroupDescription' => 'Endpoints related to auth',
            ]),
        ]);
        $endpoint2 = new OutputEndpointData([
            'uri' => '/profiles',
            'httpMethods' => [Request::METHOD_GET],
            'metadata' => new Metadata([
                'groupName' => 'Users',
                'subgroup' => 'Profiles',
                'subgroupDescription' => 'User profile management',
            ]),
        ]);

        $groupedEndpoints = [[
            'name' => 'Users',
            'description' => 'User operations',
            'endpoints' => [$endpoint1, $endpoint2],
        ]];

        /** @var array{tags: list<array<string, string>>} $root */
        $root = $this->generator->root([], $groupedEndpoints);

        expect($root)
            ->toHaveKey('tags')
            ->and($root['tags'])
            ->toBe([
                ['name' => 'Users', 'description' => 'User operations'],
                [
                    'name' => 'Users Authentication',
                    'parent' => 'Users',
                    'x-displayName' => 'Authentication',
                    'description' => 'Endpoints related to auth',
                ],
                [
                    'name' => 'Users Profiles',
                    'parent' => 'Users',
                    'x-displayName' => 'Profiles',
                    'description' => 'User profile management',
                ],
            ])
            ->and($root)->not->toHaveKey('x-tagGroups');
    });

    it('continues processing endpoints after encountering one without subgroup', function (): void {
        $endpoint1 = new OutputEndpointData([
            'uri' => '/no-subgroup',
            'httpMethods' => [Request::METHOD_GET],
            'metadata' => new Metadata([
                'groupName' => 'Mixed',
                'subgroup' => '',
            ]),
        ]);

        $endpoint2 = new OutputEndpointData([
            'uri' => '/with-subgroup',
            'httpMethods' => [Request::METHOD_GET],
            'metadata' => new Metadata([
                'groupName' => 'Mixed',
                'subgroup' => 'Valid',
                'subgroupDescription' => 'Valid subgroup',
            ]),
        ]);

        $groupedEndpoints = [[
            'name' => 'Mixed',
            'description' => '',
            'endpoints' => [$endpoint1, $endpoint2],
        ]];

        /** @var array{tags: list<array<string, string>>} $root */
        $root = $this->generator->root([], $groupedEndpoints);

        expect(array_column($root['tags'], 'name'))->toContain('Mixed Valid');
    });

    it('avoids duplicate subgroup tags across endpoints', function (): void {
        $metadata1 = new Metadata([
            'groupName' => 'Products',
            'subgroup' => 'Catalog',
        ]);

        $metadata2 = new Metadata([
            'groupName' => 'Products',
            'subgroup' => 'Details',
        ]);

        $endpoint1 = new OutputEndpointData([
            'uri' => '/endpoint/1',
            'httpMethods' => [Request::METHOD_GET],
            'metadata' => $metadata1,
        ]);
        $endpoint2 = new OutputEndpointData([
            'uri' => '/endpoint/2',
            'httpMethods' => [Request::METHOD_GET],
            'metadata' => $metadata1,
        ]);
        $endpoint3 = new OutputEndpointData([
            'uri' => '/endpoint/3',
            'httpMethods' => [Request::METHOD_GET],
            'metadata' => $metadata2,
        ]);

        $groupedEndpoints = [[
            'name' => 'Products',
            'description' => 'desc',
            'endpoints' => [$endpoint1, $endpoint2, $endpoint3],
        ]];

        /** @var array{tags: list<array<string, string>>} $root */
        $root = $this->generator->root([], $groupedEndpoints);

        $tagNames = new Collection($root['tags'])->pluck('name');

        expect($tagNames)->toContain('Products Catalog', 'Products Details')
            ->and($tagNames->filter(fn ($t): bool => $t === 'Products Catalog'))->toHaveCount(1);
    });

    it('sorts tag names alphabetically within each group', function (): void {
        $endpointA = new OutputEndpointData([
            'uri' => '/a',
            'httpMethods' => [Request::METHOD_GET],
            'metadata' => new Metadata([
                'groupName' => 'Sorted',
                'subgroup' => 'Zeta',
            ]),
        ]);
        $endpointB = new OutputEndpointData([
            'uri' => '/b',
            'httpMethods' => [Request::METHOD_GET],
            'metadata' => new Metadata([
                'groupName' => 'Sorted',
                'subgroup' => 'Alpha',
            ]),
        ]);

        $groupedEndpoints = [[
            'name' => 'Sorted',
            'description' => '',
            'endpoints' => [$endpointA, $endpointB],
        ]];

        /** @var array{tags: list<array<string, string>>} $root */
        $root = $this->generator->root([], $groupedEndpoints);

        expect(array_column($root['tags'], 'name'))->toBe(['Sorted', 'Sorted Alpha', 'Sorted Zeta']);
    });

    it('keeps endpoints without subgroup directly in the group', function (): void {
        $endpoint = new OutputEndpointData([
            'uri' => '/users',
            'httpMethods' => [Request::METHOD_GET],
            'metadata' => new Metadata([
                'groupName' => 'Users',
            ]),
        ]);

        $groupedEndpoints = [[
            'name' => 'Users',
            'description' => 'User operations',
            'endpoints' => [$endpoint],
        ]];

        /** @var array{tags: list<array<string, string>>} $root */
        $root = $this->generator->root([], $groupedEndpoints);
        /** @var array{tags: list<string>} $pathItem */
        $pathItem = $this->generator->pathItem([], $groupedEndpoints, $endpoint);

        expect($root['tags'])->toBe([['name' => 'Users', 'description' => 'User operations']])
            ->and($pathItem['tags'])->toBe(['Users']);
    });

    it('does not duplicate tags if the same subgroup appears multiple times', function (): void {
        $metadata = new Metadata([
            'groupName' => 'Users',
            'subgroup' => 'Authentication',
            'subgroupDescription' => 'Duplicate test',
        ]);

        $endpoint1 = new OutputEndpointData([
            'uri' => '/auth/login',
            'httpMethods' => [Request::METHOD_GET],
            'metadata' => $metadata,
        ]);
        $endpoint2 = new OutputEndpointData([
            'uri' => '/auth/register',
            'httpMethods' => [Request::METHOD_GET],
            'metadata' => $metadata,
        ]);

        $groupedEndpoints = [[
            'name' => 'Users',
            'description' => '',
            'endpoints' => [$endpoint1, $endpoint2],
        ]];

        /** @var array{tags: list<array<string, string>>} $root */
        $root = $this->generator->root([], $groupedEndpoints);

        $names = array_column($root['tags'], 'name');
        $count = array_count_values($names);

        expect($count['Users Authentication'])->toBe(1);
    });

    it('keeps the first description of a subgroup', function (): void {
        $endpoints = array_map(fn (string $description): OutputEndpointData => new OutputEndpointData([
            'uri' => '/users',
            'httpMethods' => [Request::METHOD_GET],
            'metadata' => new Metadata([
                'groupName' => 'Users',
                'subgroup' => 'Profiles',
                'subgroupDescription' => $description,
            ]),
        ]), ['First', 'Second']);

        /** @var array{tags: list<array<string, string>>} $root */
        $root = $this->generator->root([], [['name' => 'Users', 'description' => '', 'endpoints' => $endpoints]]);

        expect(array_column($root['tags'], 'description'))->toBe(['', 'First']);
    });

    it('adds tags for pathItem method', function (): void {
        $endpoint = new OutputEndpointData([
            'uri' => '/settings',
            'httpMethods' => [Request::METHOD_GET],
            'metadata' => new Metadata([
                'groupName' => 'Users',
                'subgroup' => 'Settings',
            ]),
        ]);

        /** @var array{tags: list<string>} $pathItem */
        $pathItem = $this->generator->pathItem([], [], $endpoint);

        expect($pathItem['tags'])->toBe(['Users Settings']);
    });
});
