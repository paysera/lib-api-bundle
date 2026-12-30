<?php
declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Tests\Unit\Service;

use Paysera\Bundle\ApiBundle\Service\ErrorBuilder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\GoneHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotAcceptableHttpException;
use Symfony\Component\HttpKernel\Exception\PreconditionFailedHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Throwable;

class ErrorBuilderTest extends TestCase
{
    /**
     * @dataProvider clientErrorProvider
     */
    public function testClientErrorKeepsItsStatusCode(
        int $expectedStatusCode,
        string $expectedCode,
        string $expectedMessage,
        Throwable $exception
    ): void {
        $error = $this->createErrorBuilder()->createErrorFromException($exception);

        $this->assertSame($expectedStatusCode, $error->getStatusCode());
        $this->assertSame($expectedCode, $error->getCode());
        $this->assertSame($expectedMessage, $error->getMessage());
    }

    /**
     * @return array<string, array{int, string, string, Throwable}>
     */
    public static function clientErrorProvider(): array
    {
        return [
            '406' => [
                406,
                'not_acceptable',
                'Unknown request or response format',
                new NotAcceptableHttpException('Internal detail'),
            ],
            '409' => [
                409,
                'conflict',
                'Request conflicts with the current state of the resource',
                new ConflictHttpException('Internal detail'),
            ],
            '410' => [410, 'gone', 'Resource is no longer available', new GoneHttpException('Internal detail')],
            '412' => [
                412,
                'precondition_failed',
                'Precondition given in the request failed',
                new PreconditionFailedHttpException('Internal detail'),
            ],
            '415' => [
                415,
                'unsupported_media_type',
                'Format of the request content is not supported',
                new UnsupportedMediaTypeHttpException('Internal detail'),
            ],
            '422' => [
                422,
                'unprocessable_entity',
                'Request content cannot be processed',
                new UnprocessableEntityHttpException('Internal detail'),
            ],
            '429' => [
                429,
                'rate_limit_exceeded',
                'Too many requests',
                new TooManyRequestsHttpException(30, 'Internal detail'),
            ],
            'status given as a number' => [
                409,
                'conflict',
                'Request conflicts with the current state of the resource',
                new HttpException(409, 'Internal detail'),
            ],
            'status without a code of its own' => [
                423,
                'invalid_request',
                'Request content is invalid',
                new HttpException(423, 'Internal detail'),
            ],
            'last client error status' => [
                499,
                'invalid_request',
                'Request content is invalid',
                new HttpException(499, 'Internal detail'),
            ],
        ];
    }

    /**
     * @dataProvider unchangedErrorProvider
     */
    public function testOtherHttpErrorsStayAsTheyWere(
        int $expectedStatusCode,
        string $expectedCode,
        Throwable $exception
    ): void {
        $error = $this->createErrorBuilder()->createErrorFromException($exception);

        $this->assertSame($expectedStatusCode, $error->getStatusCode());
        $this->assertSame($expectedCode, $error->getCode());
    }

    /**
     * @return array<string, array{int, string, Throwable}>
     */
    public static function unchangedErrorProvider(): array
    {
        return [
            '400' => [400, 'invalid_request', new HttpException(400, 'Internal detail')],
            '401' => [401, 'unauthorized', new HttpException(401, 'Internal detail')],
            '403' => [403, 'forbidden', new HttpException(403, 'Internal detail')],
            '404' => [404, 'not_found', new HttpException(404, 'Internal detail')],
            '500' => [500, 'internal_server_error', new HttpException(500, 'Internal detail')],
            '503' => [500, 'internal_server_error', new ServiceUnavailableHttpException(30, 'Internal detail')],
            'status below 400' => [500, 'internal_server_error', new HttpException(302, 'Internal detail')],
            'status not set' => [500, 'internal_server_error', new HttpException(0, 'Internal detail')],
        ];
    }

    /**
     * @dataProvider wrongMethodProvider
     */
    public function testWrongMethodGetsItsOwnCode(Throwable $exception): void
    {
        $error = $this->createErrorBuilder()->createErrorFromException($exception);

        $this->assertSame(405, $error->getStatusCode());
        $this->assertSame('method_not_allowed', $error->getCode());
        $this->assertSame('Provided method not allowed for this url', $error->getMessage());
    }

    /**
     * @return array<string, array{Throwable}>
     */
    public static function wrongMethodProvider(): array
    {
        return [
            'status given as a number' => [new HttpException(405, 'Internal detail')],
            'exception of the kernel' => [new MethodNotAllowedHttpException(['GET'], 'Internal detail')],
            'exception of the router' => [new MethodNotAllowedException(['GET'], 'Internal detail')],
        ];
    }

    private function createErrorBuilder(): ErrorBuilder
    {
        $errorBuilder = new ErrorBuilder();
        $errorBuilder->configureError('invalid_request', 400, 'Request content is invalid');
        $errorBuilder->configureError('unauthorized', 401, 'You have not provided any credentials or they are invalid');
        $errorBuilder->configureError('forbidden', 403, 'You have no rights to access requested resource');
        $errorBuilder->configureError('not_found', 404, 'Resource was not found');
        $errorBuilder->configureError('internal_server_error', 500, 'Unexpected internal system error');
        $errorBuilder->configureError('not_acceptable', 406, 'Unknown request or response format');

        return $errorBuilder;
    }
}
