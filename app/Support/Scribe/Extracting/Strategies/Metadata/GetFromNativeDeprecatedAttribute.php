<?php

declare(strict_types=1);

namespace App\Support\Scribe\Extracting\Strategies\Metadata;

use Knuckles\Camel\Extraction\ExtractedEndpointData;
use Knuckles\Scribe\Extracting\Strategies\Strategy;

/**
 * Marks an endpoint as deprecated when its method has PHP's native #[\Deprecated] attribute.
 */
final class GetFromNativeDeprecatedAttribute extends Strategy
{
    /**
     * @param  array<string, mixed>  $settings
     * @return array{deprecated: true, description: string}|null
     */
    #[\Override]
    public function __invoke(ExtractedEndpointData $endpointData, array $settings = []): ?array
    {
        $attribute = ($endpointData->method?->getAttributes(\Deprecated::class) ?? [])[0] ?? null;

        if ($attribute === null) {
            return null;
        }

        $deprecated = $attribute->newInstance();

        $notice = '**Deprecated'.($deprecated->since === null ? '' : ' since '.$deprecated->since).'**'
            .($deprecated->message === null ? '' : ': '.$deprecated->message);

        return [
            'deprecated' => true,
            'description' => mb_trim($notice."\n\n".$endpointData->metadata->description),
        ];
    }
}
