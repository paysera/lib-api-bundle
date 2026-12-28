<?php
declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Tests\Functional;

use Paysera\Bundle\ApiBundle\Entity\RestRequestOptions;
use Paysera\Bundle\ApiBundle\Exception\ApiException;
use Paysera\Bundle\ApiBundle\Service\RestRequestHelper;
use Paysera\Bundle\ApiBundle\Tests\Unit\Helper\HttpKernelHelper;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\GetResponseForExceptionEvent;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotAcceptableHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Throwable;

class FunctionalClientErrorTest extends FunctionalTestCase
{
    /**
     * @dataProvider exceptionProvider
     */
    public function testExceptionThrownForRestRequestGivesItsStatusCode(
        int $expectedStatusCode,
        array $expectedContent,
        Throwable $exception
    ): void {
        $response = $this->dispatchException($exception);

        $this->assertSame($expectedStatusCode, $response->getStatusCode());
        $this->assertSame($expectedContent, json_decode($response->getContent(), true));
    }

    /**
     * @return array<string, array{int, array<string, string>, Throwable}>
     */
    public static function exceptionProvider(): array
    {
        return [
            '406 takes the configured message' => [
                406,
                ['error' => 'not_acceptable', 'error_description' => 'Unknown request or response format'],
                new NotAcceptableHttpException('Internal detail'),
            ],
            '409' => [
                409,
                [
                    'error' => 'conflict',
                    'error_description' => 'Request conflicts with the current state of the resource',
                ],
                new ConflictHttpException('Internal detail'),
            ],
            '429' => [
                429,
                ['error' => 'rate_limit_exceeded', 'error_description' => 'Too many requests'],
                new TooManyRequestsHttpException(30, 'Internal detail'),
            ],
            'status without a code of its own' => [
                423,
                ['error' => 'invalid_request', 'error_description' => 'Request content is invalid'],
                new HttpException(423, 'Internal detail'),
            ],
            '405 has its own code' => [
                405,
                [
                    'error' => 'method_not_allowed',
                    'error_description' => 'Provided method not allowed for this url',
                ],
                new MethodNotAllowedHttpException(['GET'], 'Internal detail'),
            ],
            'method_not_allowed without a status code takes the configured one' => [
                405,
                [
                    'error' => 'method_not_allowed',
                    'error_description' => 'Provided method not allowed for this url',
                ],
                new ApiException(ApiException::METHOD_NOT_ALLOWED),
            ],
            'server error stays as it was' => [
                500,
                ['error' => 'internal_server_error', 'error_description' => 'Unexpected internal system error'],
                new HttpException(503, 'Internal detail'),
            ],
        ];
    }

    private function dispatchException(Throwable $exception): Response
    {
        $dispatcher = $this->setUpContainer('basic')->get('event_dispatcher');
        $request = new Request();
        $request->attributes->set(RestRequestHelper::REST_OPTIONS_KEY, new RestRequestOptions());

        $eventClass = class_exists(ExceptionEvent::class)
            ? ExceptionEvent::class
            : GetResponseForExceptionEvent::class
        ;
        $event = new $eventClass($this->kernel, $request, HttpKernelHelper::getMainRequestConstValue(), $exception);

        if ($dispatcher instanceof EventDispatcherInterface) {
            $dispatcher->dispatch($event, KernelEvents::EXCEPTION);
        } else {
            $dispatcher->dispatch(KernelEvents::EXCEPTION, $event);
        }

        return $event->getResponse();
    }
}
