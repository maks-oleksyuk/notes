<?php

declare(strict_types=1);

use App\Support\Scribe\Extracting\Strategies\Responses\AppDefaultResponses;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Knuckles\Camel\Extraction\ExtractedEndpointData;
use Knuckles\Camel\Extraction\Parameter;
use Knuckles\Camel\Extraction\Response as ScribeResponse;
use Knuckles\Camel\Extraction\ResponseCollection;
use Knuckles\Scribe\Tools\DocumentationConfig;
use Symfony\Component\HttpFoundation\Response as HttpFoundationResponse;

covers(AppDefaultResponses::class);

function scribeEndpoint(): ExtractedEndpointData
{
    return ExtractedEndpointData::fromRoute(new Route([Request::METHOD_GET], '/test-uri', ['uses' => fn (): null => null]));
}

/**
 * @return array<int, array{status: int, description: string, content?: string, headers: array<string, string>}>
 */
function defaultResponses(ExtractedEndpointData $endpoint): array
{
    return new AppDefaultResponses(new DocumentationConfig)($endpoint);
}

/**
 * @return array{status: int, description: string, content: string, headers: array<string, string>}
 */
function problemResponse(int $status, string $title, string $extra = ''): array
{
    return [
        'status' => $status,
        'description' => $title,
        'content' => '{"title":"'.$title.'","status":'.$status.',"detail":"string","instance":"/test-uri"'.$extra.'}',
        'headers' => ['Content-Type' => 'application/problem+json'],
    ];
}

/**
 * @param  array<string, string>  $descriptions  parameter name => description
 * @return array<string, Parameter>
 */
function scribeParameters(array $descriptions): array
{
    $parameters = [];

    foreach ($descriptions as $name => $description) {
        $parameters[$name] = new Parameter(['name' => $name, 'description' => $description]);
    }

    return $parameters;
}

describe('Scribe | AppDefaultResponses', function (): void {
    it('fills in missing response descriptions from the status text', function (int $status, string $description, string $expected): void {
        $endpoint = scribeEndpoint();
        $endpoint->responses = new ResponseCollection([new ScribeResponse(['status' => $status, 'description' => $description])]);

        defaultResponses($endpoint);
        $response = $endpoint->responses->first();
        assert($response instanceof ScribeResponse);

        expect($response->description)->toBe($expected);
    })->with([
        'standard status' => [HttpFoundationResponse::HTTP_OK, '', 'OK'],
        'non-standard status' => [299, '', ''],
        'existing description' => [HttpFoundationResponse::HTTP_OK, 'Custom', 'Custom'],
    ]);

    it('always documents throttling and downtime', function (): void {
        expect(defaultResponses(scribeEndpoint()))->toBe([
            problemResponse(HttpFoundationResponse::HTTP_TOO_MANY_REQUESTS, 'Too Many Requests'),
            problemResponse(HttpFoundationResponse::HTTP_SERVICE_UNAVAILABLE, 'Service Unavailable'),
        ]);
    });

    it('documents auth and not-found errors when they apply', function (): void {
        $endpoint = scribeEndpoint();
        $endpoint->metadata->authenticated = true;
        $endpoint->urlParameters = ['id' => new Parameter(['name' => 'id'])];

        expect(array_column(defaultResponses($endpoint), 'status'))->toBe([
            HttpFoundationResponse::HTTP_UNAUTHORIZED,
            HttpFoundationResponse::HTTP_FORBIDDEN,
            HttpFoundationResponse::HTTP_NOT_FOUND,
            HttpFoundationResponse::HTTP_TOO_MANY_REQUESTS,
            HttpFoundationResponse::HTTP_SERVICE_UNAVAILABLE,
        ]);
    });

    it('documents a validation error listing every parameter', function (array $query, array $body, string $errors): void {
        $endpoint = scribeEndpoint();
        /** @var array<string, string> $query */
        /** @var array<string, string> $body */
        $endpoint->queryParameters = scribeParameters($query);
        $endpoint->bodyParameters = scribeParameters($body);

        expect(defaultResponses($endpoint)[0])->toBe(problemResponse(HttpFoundationResponse::HTTP_UNPROCESSABLE_ENTITY, 'Unprocessable Content', ',"errors":'.$errors));
    })->with([
        'query and body' => [['q' => 'query / 📑'], ['b' => 'body / 📑'], '{"q":["query / 📑"],"b":["body / 📑"]}'],
        'body only' => [[], ['b' => 'body'], '{"b":["body"]}'],
        'query only' => [['q' => 'query'], [], '{"q":["query"]}'],
    ]);

    it('skips defaults for statuses the endpoint already documents', function (): void {
        $endpoint = scribeEndpoint();
        $endpoint->responses = new ResponseCollection([new ScribeResponse(['status' => HttpFoundationResponse::HTTP_TOO_MANY_REQUESTS])]);

        expect(defaultResponses($endpoint))->toBe([problemResponse(HttpFoundationResponse::HTTP_SERVICE_UNAVAILABLE, 'Service Unavailable')]);
    });

    it('falls back to empty content when the payload cannot be encoded', function (): void {
        $endpoint = scribeEndpoint();
        new ReflectionProperty($endpoint, 'uri')->setValue($endpoint, "\xB1invalid-uri");
        $endpoint->bodyParameters = ['broken' => new Parameter(['name' => 'broken', 'description' => "\xB1invalid"])];

        expect(array_column(defaultResponses($endpoint), 'content'))->toBe(['', '', '']);
    });
});
