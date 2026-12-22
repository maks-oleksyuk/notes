<?php

declare(strict_types=1);

use App\Support\Scribe\Extracting\Strategies\Responses\AppResponseAttributes;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Knuckles\Camel\Extraction\ExtractedEndpointData;
use Knuckles\Scribe\Tools\ConsoleOutputUtils;
use Knuckles\Scribe\Tools\DocumentationConfig;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\Response as HttpFoundationResponse;
use Tests\Fixtures\Scribe\ResponseAttributesController;

covers(AppResponseAttributes::class);

/**
 * @return list<array{status: int, description: string, content: string}>
 */
function attributeResponses(string $action): array
{
    $endpoint = ExtractedEndpointData::fromRoute(
        new Route([Request::METHOD_POST], 'api/v1/test', ['uses' => ResponseAttributesController::class.'@'.$action]),
    );

    /** @var list<array{status: int, description: string, content: string}> $responses */
    $responses = new AppResponseAttributes(new DocumentationConfig)($endpoint);

    return $responses;
}

/**
 * @return array<array-key, mixed>
 */
function attributeData(string $action): array
{
    /** @var array{data: array<array-key, mixed>} $content */
    $content = json_decode(attributeResponses($action)[0]['content'], true);

    return $content['data'];
}

function isAtomDate(mixed $value): bool
{
    return is_string($value) && DateTimeImmutable::createFromFormat(DATE_ATOM, $value) !== false;
}

describe('Scribe | AppResponseAttributes', function (): void {
    it('renders an array-backed resource from its @property shape', function (): void {
        $responses = attributeResponses('arrayResource');
        /** @var array{token: mixed, token_type: mixed, expires_at: mixed} $data */
        $data = attributeData('arrayResource');

        expect($responses)->toHaveCount(1)
            ->and($responses[0])->toMatchArray(['status' => HttpFoundationResponse::HTTP_CREATED, 'description' => 'Created'])
            ->and($data)->toHaveKeys(['token', 'token_type', 'expires_at'])
            ->and($data['token'])->toBeString()->not->toBeEmpty()
            ->and($data['token_type'])->toBe('Bearer')
            ->and(isAtomDate($data['expires_at']))->toBeTrue();
    });

    it('builds examples for list, nullable, union, keyed and nested shape types', function (): void {
        /** @var array{tags: list<mixed>, rows: list<array<string, mixed>>, count: mixed, score: mixed, quoted: mixed, 9: mixed, pair: list<mixed>, email: string, items: list<array<string, mixed>>, created_at: mixed} $data */
        $data = attributeData('shapeResource');

        expect($data['tags'])->toHaveCount(1)
            ->and($data['tags'][0])->toBeString()
            ->and($data['rows'])->toHaveCount(1)
            ->and($data['rows'][0])->toHaveKey('id')
            ->and($data['count'])->toBeInt()
            ->and($data['score'])->toBeInt()
            ->and($data['quoted'])->toBeBool()
            ->and($data[9])->toBeString()
            ->and($data['pair'])->toHaveCount(2)
            ->and($data['pair'][0])->toBeInt()
            ->and($data['pair'][1])->toBeBool()
            ->and(filter_var($data['email'], FILTER_VALIDATE_EMAIL))->toBe($data['email'])
            ->and($data['items'])->toHaveCount(1)
            ->and($data['items'][0])->toHaveKey('id')
            ->and(isAtomDate($data['created_at']))->toBeTrue();
    });

    it('keeps the default behaviour for model-backed resources', function (): void {
        $responses = attributeResponses('modelResource');

        expect($responses)->toHaveCount(1)
            ->and($responses[0]['status'])->toBe(HttpFoundationResponse::HTTP_OK)
            ->and(attributeData('modelResource'))->toHaveKey('id');
    });

    it('infers the model from the @property $resource docblock', function (string $action): void {
        $data = attributeData($action);

        expect(filter_var($data['email'], FILTER_VALIDATE_EMAIL))->toBeString();
    })->with(['short class name' => 'inferredModelResource', 'fully qualified class' => 'fullyQualifiedModelResource']);

    it('falls back to the default behaviour without a typed $resource docblock', function (string $action, array $expected): void {
        ConsoleOutputUtils::bootstrapOutput($output = new BufferedOutput);

        expect(attributeData($action))->toBe($expected)
            ->and($output->fetch())->toContain("Couldn't detect an Eloquent API resource model");
    })->with([
        'no $resource property' => ['untypedResource', ['untyped' => true]],
        'no docblock' => ['plainResource', ['plain' => true]],
    ]);
});
