<?php
declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Tests\Unit\Listener;

use Exception;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryTestCase;
use Paysera\Bundle\ApiBundle\Entity\Error;
use Paysera\Bundle\ApiBundle\Listener\RestExceptionListener;
use Paysera\Bundle\ApiBundle\Service\ErrorBuilderInterface;
use Paysera\Bundle\ApiBundle\Service\ResponseBuilder;
use Paysera\Bundle\ApiBundle\Service\RestRequestHelper;
use Paysera\Bundle\ApiBundle\Tests\Unit\Helper\HttpKernelHelper;
use Paysera\Component\Normalization\CoreNormalizer;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\GetResponseForExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Throwable;
use Symfony\Component\HttpKernel\HttpKernelInterface;

class RestExceptionListenerTest extends MockeryTestCase
{
    /**
     * @dataProvider provider
     *
     * @param bool $restRequest
     * @param int $statusCode
     * @param string|null $logLevel
     */
    public function testOnKernelException(bool $restRequest, int $statusCode = 400, ?string $logLevel = null)
    {
        $helper = Mockery::mock(RestRequestHelper::class);
        $errorBuilder = Mockery::mock(ErrorBuilderInterface::class);
        $coreNormalizer = Mockery::mock(CoreNormalizer::class);
        $responseBuilder = Mockery::mock(ResponseBuilder::class);
        $logger = Mockery::mock(LoggerInterface::class);
        $kernel = Mockery::mock(HttpKernelInterface::class);

        $listener = new RestExceptionListener(
            $helper,
            $errorBuilder,
            $coreNormalizer,
            $responseBuilder,
            $logger
        );
        $request = new Request();

        $exception = new Exception('My custom exception');
        if (class_exists('Symfony\Component\HttpKernel\Event\ExceptionEvent')) {
            $event = new ExceptionEvent(
                $kernel,
                $request,
                HttpKernelHelper::getMainRequestConstValue(),
                $exception
            );
        } else {
            $event = new GetResponseForExceptionEvent(
                $kernel,
                $request,
                HttpKernelHelper::getMainRequestConstValue(),
                $exception
            );
        }

        $helper->shouldReceive('isRestRequest')->with($request)->andReturn($restRequest);

        $error = (new Error())->setCode('custom');
        $response = new Response('custom error', $statusCode);
        $errorBuilder
            ->shouldReceive('createErrorFromException')
            ->with($exception)
            ->andReturn($error)
        ;
        $coreNormalizer
            ->shouldReceive('normalize')
            ->with($error)
            ->andReturn(['error' => 'custom'])
        ;
        $responseBuilder
            ->shouldReceive('buildResponse')
            ->with(['error' => 'custom'], Response::HTTP_BAD_REQUEST)
            ->andReturn($response)
        ;

        $logger->shouldReceive('debug');
        if ($logLevel !== null) {
            $logger->shouldReceive('log')->once()->withSomeOfArgs($logLevel);
        }

        $listener->onKernelException($event);

        if ($restRequest) {
            $this->assertSame($response, $event->getResponse());
        } else {
            $this->assertNull($event->getResponse());
        }
    }

    /**
     * @dataProvider errorPathRequestProvider
     */
    public function testOnUnmatchedRouteException(
        bool $expectedHandled,
        string $uri,
        ?HttpException $exception = null,
        bool $mainRequest = true,
        bool $routeMatched = false,
        ?string $expectedAllowHeader = null
    ): void {
        $helper = Mockery::mock(RestRequestHelper::class);
        $errorBuilder = Mockery::mock(ErrorBuilderInterface::class);
        $coreNormalizer = Mockery::mock(CoreNormalizer::class);
        $responseBuilder = Mockery::mock(ResponseBuilder::class);
        $logger = Mockery::mock(LoggerInterface::class);

        $listener = new RestExceptionListener(
            $helper,
            $errorBuilder,
            $coreNormalizer,
            $responseBuilder,
            $logger,
            ['^/other/', '^/rest/']
        );
        $request = Request::create($uri);
        if ($routeMatched) {
            $request->attributes->set('_route', 'some_route');
        }
        $exception = $exception ?? new NotFoundHttpException('No route found', new ResourceNotFoundException());
        $requestType = $mainRequest ? HttpKernelHelper::getMainRequestConstValue() : HttpKernelInterface::SUB_REQUEST;
        $event = $this->createExceptionEvent($request, $exception, $requestType);

        $error = (new Error())->setCode('not_found')->setStatusCode($exception->getStatusCode());
        $response = new Response('not found', $exception->getStatusCode());
        $errorBuilder->shouldReceive('createErrorFromException')->with($exception)->andReturn($error);
        $coreNormalizer->shouldReceive('normalize')->with($error)->andReturn(['error' => 'not_found']);
        $responseBuilder
            ->shouldReceive('buildResponse')
            ->with(['error' => 'not_found'], $exception->getStatusCode())
            ->andReturn($response)
        ;
        $logger->shouldReceive('debug', 'log');

        $listener->onUnmatchedRouteException($event);

        $this->assertSame($expectedHandled ? $response : null, $event->getResponse());
        $this->assertSame($expectedAllowHeader, $response->headers->get('Allow'));
    }

    public function testOnKernelExceptionTakesNoHeadersOfTheException(): void
    {
        $helper = Mockery::mock(RestRequestHelper::class);
        $errorBuilder = Mockery::mock(ErrorBuilderInterface::class);
        $coreNormalizer = Mockery::mock(CoreNormalizer::class);
        $responseBuilder = Mockery::mock(ResponseBuilder::class);
        $logger = Mockery::mock(LoggerInterface::class);
        $listener = new RestExceptionListener($helper, $errorBuilder, $coreNormalizer, $responseBuilder, $logger);
        $request = new Request();
        $exception = new UnauthorizedHttpException('Basic realm="api"');
        $event = $this->createExceptionEvent($request, $exception, HttpKernelHelper::getMainRequestConstValue());

        $helper->shouldReceive('isRestRequest')->with($request)->andReturn(true);
        $error = (new Error())->setCode('unauthorized')->setStatusCode(401);
        $errorBuilder->shouldReceive('createErrorFromException')->with($exception)->andReturn($error);
        $coreNormalizer->shouldReceive('normalize')->with($error)->andReturn(['error' => 'unauthorized']);
        $responseBuilder
            ->shouldReceive('buildResponse')
            ->with(['error' => 'unauthorized'], 401)
            ->andReturn(new Response('{}', 401))
        ;
        $logger->shouldReceive('debug', 'log');

        $listener->onKernelException($event);

        $this->assertFalse($event->getResponse()->headers->has('WWW-Authenticate'));
    }

    public function testOnKernelExceptionTakesTheExceptionOfTheEventWhenItHasOne(): void
    {
        $helper = Mockery::mock(RestRequestHelper::class);
        $errorBuilder = Mockery::mock(ErrorBuilderInterface::class);
        $coreNormalizer = Mockery::mock(CoreNormalizer::class);
        $responseBuilder = Mockery::mock(ResponseBuilder::class);
        $logger = Mockery::mock(LoggerInterface::class);
        $listener = new RestExceptionListener($helper, $errorBuilder, $coreNormalizer, $responseBuilder, $logger);
        $exception = new Exception('Exception of the event');
        $event = new EventWithExceptionAndThrowable(new Request(), $exception, new Exception('Throwable of the event'));

        $helper->shouldReceive('isRestRequest')->andReturn(true);
        $error = (new Error())->setCode('custom');
        $errorBuilder->shouldReceive('createErrorFromException')->once()->with($exception)->andReturn($error);
        $coreNormalizer->shouldReceive('normalize')->andReturn(['error' => 'custom']);
        $responseBuilder->shouldReceive('buildResponse')->andReturn(new Response('{}', 400));
        $logger->shouldReceive('debug');
        $logger->shouldReceive('log')->once()->with('warning', 'Exception of the event', ['exception' => $exception]);

        $listener->onKernelException($event);

        $this->assertSame(400, $event->getResponse()->getStatusCode());
    }

    /**
     * @dataProvider unmatchedRouteLoggingProvider
     * @param array<string, int|string> $expectedContext
     */
    public function testOnUnmatchedRouteExceptionLogsUnlessSymfonyDoes(
        bool $loggedBySymfony,
        HttpException $exception,
        int $expectedLogs,
        string $expectedLevel,
        array $expectedContext
    ): void {
        $errorBuilder = Mockery::mock(ErrorBuilderInterface::class);
        $coreNormalizer = Mockery::mock(CoreNormalizer::class);
        $responseBuilder = Mockery::mock(ResponseBuilder::class);
        $logger = Mockery::mock(LoggerInterface::class);
        $listener = new RestExceptionListener(
            Mockery::mock(RestRequestHelper::class),
            $errorBuilder,
            $coreNormalizer,
            $responseBuilder,
            $logger,
            ['^/rest/'],
            $loggedBySymfony
        );
        $event = $this->createExceptionEvent(
            Request::create('/rest/unknown'),
            $exception,
            HttpKernelHelper::getMainRequestConstValue()
        );

        $error = (new Error())->setCode('not_found')->setStatusCode($exception->getStatusCode());
        $errorBuilder->shouldReceive('createErrorFromException')->andReturn($error);
        $coreNormalizer->shouldReceive('normalize')->andReturn(['error' => 'not_found']);
        $responseBuilder
            ->shouldReceive('buildResponse')
            ->andReturn(new Response('{}', $exception->getStatusCode()))
        ;
        $logger->shouldReceive('debug')->times($expectedLogs)->with('Setting error response', ['{}']);
        $logger
            ->shouldReceive('log')
            ->times($expectedLogs)
            ->with($expectedLevel, 'No route found', Mockery::on(function ($context) use ($expectedContext): bool {
                return $context === $expectedContext;
            }))
        ;

        $listener->onUnmatchedRouteException($event);

        $this->assertSame($exception->getStatusCode(), $event->getResponse()->getStatusCode());
    }

    /**
     * @return array<string, array{bool, HttpException, int, string, array<string, int|string>}>
     */
    public function unmatchedRouteLoggingProvider(): array
    {
        $notFound = new NotFoundHttpException(
            'No route found for "GET /rest/unknown"',
            new ResourceNotFoundException('No routes found for "/rest/unknown".')
        );
        $notFoundContext = ['status_code' => 404, 'exception_class' => NotFoundHttpException::class];

        return [
            'Symfony logs the exception' => [true, $notFound, 0, 'notice', $notFoundContext],
            'nobody else logs an unknown path' => [false, $notFound, 1, 'notice', $notFoundContext],
            'nobody else logs a wrong method' => [
                false,
                new MethodNotAllowedHttpException(
                    ['POST'],
                    'No route found for "GET /rest/unknown": Method Not Allowed (Allow: POST)',
                    new MethodNotAllowedException(['POST'])
                ),
                1,
                'warning',
                ['status_code' => 405, 'exception_class' => MethodNotAllowedHttpException::class],
            ],
        ];
    }

    /**
     * @return ExceptionEvent|GetResponseForExceptionEvent
     */
    private function createExceptionEvent(Request $request, Throwable $exception, int $requestType)
    {
        $kernel = Mockery::mock(HttpKernelInterface::class);

        return class_exists('Symfony\Component\HttpKernel\Event\ExceptionEvent')
            ? new ExceptionEvent($kernel, $request, $requestType, $exception)
            : new GetResponseForExceptionEvent($kernel, $request, $requestType, $exception);
    }

    /**
     * @return array<string, array{0: bool, 1: string, 2?: HttpException|null, 3?: bool, 4?: bool, 5?: string}>
     */
    public function errorPathRequestProvider(): array
    {
        return [
            'unmatched main request on a later pattern' => [true, '/rest/unknown'],
            'unmatched main request on a percent-encoded path' => [true, '/%72est/unknown'],
            'method not allowed by the router' => [
                true,
                '/rest/known',
                new MethodNotAllowedHttpException(['POST'], 'No route found', new MethodNotAllowedException(['POST'])),
                true,
                false,
                'POST',
            ],
            'unmatched main request outside error paths' => [false, '/web/unknown'],
            '404 not thrown by the router' => [false, '/rest/unknown', new NotFoundHttpException('Not found')],
            '405 not thrown by the router' => [
                false,
                '/rest/known',
                new MethodNotAllowedHttpException(['POST'], 'Not allowed'),
            ],
            'another 404 exception caused by the router' => [
                false,
                '/rest/unknown',
                new HttpException(404, 'Not found', new ResourceNotFoundException()),
            ],
            'another 405 exception caused by the router' => [
                false,
                '/rest/known',
                new HttpException(405, 'Not allowed', new MethodNotAllowedException(['POST'])),
            ],
            'error thrown before routing' => [false, '/rest/unknown', new TooManyRequestsHttpException(30)],
            'sub-request' => [false, '/rest/unknown', null, false],
            'request with a matched route' => [false, '/rest/known', null, true, true],
        ];
    }

    public function provider()
    {
        return [
            [
                false,
            ],
            [
                true,
                400,
                'warning',
            ],
            [
                true,
                404,
                'notice',
            ],
            [
                true,
                500,
                'error',
            ],
            [
                true,
                504,
                'error',
            ],
        ];
    }
}
