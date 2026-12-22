<?php

declare(strict_types=1);

use App\Exceptions\ApiExceptionHandler;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as HttpFoundationResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

covers(ApiExceptionHandler::class);

function handleApiException(Throwable $exception, string $uri = '/api/v1/test', string $accept = 'application/json'): ?JsonResponse
{
    $request = Request::create($uri, server: ['HTTP_ACCEPT' => $accept]);

    return App::make(ApiExceptionHandler::class)($exception, $request);
}

beforeEach(function (): void {
    config(['app.debug' => false]);
});

describe('API | ExceptionHandler', function (): void {
    it('leaves non-API requests and HttpResponseException to the framework', function (string $uri, string $accept, Throwable $exception): void {
        expect(handleApiException($exception, $uri, $accept))->toBeNull();
    })->with([
        'not json' => ['/api/v1/test', 'text/html', new Exception('Error')],
        'not api' => ['/web/test', 'application/json', new Exception('Error')],
        'HttpResponseException' => ['/api/v1/test', 'application/json', new HttpResponseException(new JsonResponse(status: HttpFoundationResponse::HTTP_CONFLICT))],
    ]);

    it('renders a problem+json response', function (Throwable $exception, int $status, string $detail, bool $debug = false): void {
        config(['app.debug' => $debug]);

        $response = handleApiException($exception);

        expect($response?->getStatusCode())->toBe($status)
            ->and($response?->headers->get('Content-Type'))->toBe('application/problem+json')
            ->and($response?->getData(true))->toBe([
                'title' => HttpFoundationResponse::$statusTexts[$status],
                'status' => $status,
                'detail' => $detail,
                'instance' => '/api/v1/test',
            ]);
    })->with([
        'http exception' => [new HttpException(HttpFoundationResponse::HTTP_FORBIDDEN, 'Forbidden message'), HttpFoundationResponse::HTTP_FORBIDDEN, 'Forbidden message'],
        'authentication' => [new AuthenticationException('Unauthenticated'), HttpFoundationResponse::HTTP_UNAUTHORIZED, 'Unauthenticated'],
        'code is an error status' => [new Exception('bad request', HttpFoundationResponse::HTTP_BAD_REQUEST), HttpFoundationResponse::HTTP_BAD_REQUEST, 'Bad Request'],
        'code is another error status' => [new Exception('teapot', HttpFoundationResponse::HTTP_I_AM_A_TEAPOT), HttpFoundationResponse::HTTP_I_AM_A_TEAPOT, "I'm a teapot"],
        'code is not a status' => [new Exception('msg', 499), HttpFoundationResponse::HTTP_INTERNAL_SERVER_ERROR, 'msg', true],
        'internal error hides message' => [new RuntimeException('Internal details'), HttpFoundationResponse::HTTP_INTERNAL_SERVER_ERROR, 'Internal Server Error'],
        'internal error in debug' => [new RuntimeException('Debug detail'), HttpFoundationResponse::HTTP_INTERNAL_SERVER_ERROR, 'Debug detail', true],
        'model binding 404 hides model' => [new NotFoundHttpException(
            'No query results for model ['.User::class.'] 5',
            new ModelNotFoundException()->setModel(User::class, [5]),
        ), HttpFoundationResponse::HTTP_NOT_FOUND, 'Not Found'],
    ]);

    it('adds validation errors and keeps a custom validation status', function (?int $customStatus, int $status): void {
        $exception = ValidationException::withMessages(['field' => ['error message']]);

        if ($customStatus !== null) {
            $exception->status($customStatus);
        }

        $response = handleApiException($exception);

        expect($response?->getStatusCode())->toBe($status)
            ->and($response?->getData(true))
            ->detail->toBe($exception->getMessage())
            ->errors->toBe(['field' => ['error message']]);
    })->with([
        'default' => [null, HttpFoundationResponse::HTTP_UNPROCESSABLE_ENTITY],
        'custom' => [HttpFoundationResponse::HTTP_CONFLICT, HttpFoundationResponse::HTTP_CONFLICT],
    ]);

    it('forwards headers carried by HTTP exceptions', function (): void {
        expect(handleApiException(new MethodNotAllowedHttpException([Request::METHOD_GET, Request::METHOD_HEAD]))?->headers->get('Allow'))->toBe('GET, HEAD');
    });
});
