<?php

declare(strict_types=1);

use App\Support\Scribe\Writing\OpenApiSpecGenerators\ScalarOpenApiGenerator;
use Knuckles\Camel\Extraction\Metadata;
use Knuckles\Camel\Output\OutputEndpointData;
use Knuckles\Scribe\Tools\DocumentationConfig;
use Symfony\Component\HttpFoundation\Request;

covers(ScalarOpenApiGenerator::class);

function scalarEndpoint(string $group, string $subgroup = '', string $subgroupDescription = ''): OutputEndpointData
{
    return new OutputEndpointData([
        'uri' => '/endpoint',
        'httpMethods' => [Request::METHOD_GET],
        'metadata' => new Metadata([
            'groupName' => $group,
            'subgroup' => $subgroup,
            'subgroupDescription' => $subgroupDescription,
        ]),
    ]);
}

/**
 * @return list<array<string, string>>
 */
function scalarTags(string $group, OutputEndpointData ...$endpoints): array
{
    /** @var array{tags: list<array<string, string>>} $root */
    $root = new ScalarOpenApiGenerator(new DocumentationConfig)
        ->root([], [['name' => $group, 'description' => $group.' operations', 'endpoints' => $endpoints]]);

    return $root['tags'];
}

describe('Scribe | ScalarOpenApiGenerator', function (): void {
    it('nests subgroup tags under the group tag', function (): void {
        expect(scalarTags('Users',
            scalarEndpoint('Users', 'Authentication', 'Endpoints related to auth'),
            scalarEndpoint('Users', 'Profiles', 'User profile management'),
        ))->toBe([
            ['name' => 'Users', 'description' => 'Users operations'],
            ['name' => 'Users Authentication', 'parent' => 'Users', 'x-displayName' => 'Authentication', 'description' => 'Endpoints related to auth'],
            ['name' => 'Users Profiles', 'parent' => 'Users', 'x-displayName' => 'Profiles', 'description' => 'User profile management'],
        ]);
    });

    it('keeps processing after an endpoint without a subgroup', function (): void {
        expect(array_column(scalarTags('Mixed', scalarEndpoint('Mixed'), scalarEndpoint('Mixed', 'Valid')), 'name'))
            ->toBe(['Mixed', 'Mixed Valid']);
    });

    it('sorts subgroups and keeps only the first occurrence of each', function (): void {
        $tags = scalarTags('Sorted',
            scalarEndpoint('Sorted', 'Zeta'),
            scalarEndpoint('Sorted', 'Alpha', 'First'),
            scalarEndpoint('Sorted', 'Alpha', 'Second'),
        );

        expect(array_column($tags, 'description', 'name'))->toBe([
            'Sorted' => 'Sorted operations',
            'Sorted Alpha' => 'First',
            'Sorted Zeta' => '',
        ]);
    });

    it('tags a path item with its group and subgroup', function (string $subgroup, string $tag): void {
        /** @var array{tags: list<string>} $pathItem */
        $pathItem = new ScalarOpenApiGenerator(new DocumentationConfig)->pathItem([], [], scalarEndpoint('Users', $subgroup));

        expect($pathItem['tags'])->toBe([$tag]);
    })->with([
        'with subgroup' => ['Settings', 'Users Settings'],
        'without subgroup' => ['', 'Users'],
    ]);
});
