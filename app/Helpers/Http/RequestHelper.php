<?php

declare(strict_types=1);

namespace App\Helpers\Http;

final readonly class RequestHelper
{
    public static function toBoolean(mixed $possibleBoolean): ?bool
    {
        return filter_var($possibleBoolean, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
    }

    /**
     * @return string[]
     */
    public static function parseStringIntoArray(string $inputString): array
    {
        return $inputString
            |> explode(',', ?)
            |> array_map(trim(...), ?)
            |> (fn (array $items): array => array_filter($items, fn (string $item): bool => $item !== ''))
            |> array_values(...);
    }

    /**
     * @return int[]
     */
    public static function parseStringIntoIntArray(string $inputString): array
    {
        return $inputString
            |> self::parseStringIntoArray(...)
            |> array_filter(?, is_numeric(...))
            |> array_map(intval(...), ?)
            |> array_values(...);
    }
}
