<?php

declare(strict_types=1);

namespace App\Support\Scribe\Writing\OpenApiSpecGenerators;

use Knuckles\Camel\Extraction\Metadata;
use Knuckles\Camel\Output\OutputEndpointData;
use Knuckles\Scribe\Writing\OpenApiSpecGenerators\OpenApiGenerator;

final class ScalarOpenApiGenerator extends OpenApiGenerator
{
    /**
     * @param  array<string, mixed>  $root
     * @param  array<int, array{name: string, description: string, endpoints: array<OutputEndpointData>}>  $groupedEndpoints
     * @return array<string, mixed>
     */
    #[\Override]
    public function root(array $root, array $groupedEndpoints): array
    {
        $tags = [];

        foreach ($groupedEndpoints as $groupedEndpoint) {
            $groupName = $groupedEndpoint['name'];
            $subgroups = [];

            foreach ($groupedEndpoint['endpoints'] as $endpoint) {
                /** @var Metadata $metadata */
                $metadata = $endpoint['metadata'];

                if (blank($metadata->subgroup)) {
                    continue;
                }

                $tagName = $this->generateTagNameFromMetadata($metadata);

                $subgroups[$tagName] ??= [
                    'name' => $tagName,
                    'parent' => $groupName,
                    'x-displayName' => $metadata->subgroup,
                    'description' => $metadata->subgroupDescription,
                ];
            }

            ksort($subgroups, SORT_STRING);

            $tags[] = ['name' => $groupName, 'description' => $groupedEndpoint['description']];
            array_push($tags, ...array_values($subgroups));
        }

        $root['tags'] = $tags;

        return $root;
    }

    /**
     * @param  array<string, mixed>  $pathItem
     * @return array<string, mixed>
     */
    #[\Override]
    public function pathItem(array $pathItem, array $groupedEndpoints, OutputEndpointData $endpoint): array
    {
        /** @var Metadata $metadata */
        $metadata = $endpoint['metadata'];

        $pathItem['tags'] = [$this->generateTagNameFromMetadata($metadata)];

        return $pathItem;
    }

    private function generateTagNameFromMetadata(Metadata $metadata): string
    {
        return mb_trim($metadata->groupName.' '.$metadata->subgroup);
    }
}
