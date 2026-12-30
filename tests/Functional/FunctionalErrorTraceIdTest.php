<?php
declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Tests\Functional;

use Paysera\Bundle\ApiBundle\Entity\RestRequestOptions;
use Paysera\Bundle\ApiBundle\Exception\NotFoundApiException;
use Paysera\Bundle\ApiBundle\Service\RestRequestHelper;
use Paysera\Bundle\ApiBundle\Tests\Unit\Helper\HttpKernelHelper;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\GetResponseForExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class FunctionalErrorTraceIdTest extends FunctionalTestCase
{
    private const ERROR = ['error' => 'not_found', 'error_description' => 'Item was not found'];

    /**
     * @dataProvider traceIdProvider
     */
    public function testErrorHasTraceIdOfTheRequestWhenEnabled(?string $header, ?string $expectedTraceId): void
    {
        $expected = $expectedTraceId === null ? self::ERROR : self::ERROR + ['trace_id' => $expectedTraceId];

        $this->assertSame($expected, $this->getErrorBody('error_trace_id', $header));
    }

    /**
     * @return array<string, array{string|null, string|null}>
     */
    public static function traceIdProvider(): array
    {
        return [
            'identifier of the gateway' => ['0af7651916cd43dd8448eb211c80319c', '0af7651916cd43dd8448eb211c80319c'],
            'all allowed characters' => ['Az09._-', 'Az09._-'],
            '200 characters' => [str_repeat('a', 200), str_repeat('a', 200)],
            'no header' => [null, null],
            'empty' => ['', null],
            '201 characters' => [str_repeat('a', 201), null],
            'space' => ['abc def', null],
            'markup' => ['<script>', null],
            'quote' => ['abc"def', null],
            'new line at the end' => ["abc\n", null],
            'not ASCII' => ['abcž', null],
        ];
    }

    public function testErrorHasNoTraceIdByDefault(): void
    {
        $this->assertSame(self::ERROR, $this->getErrorBody('basic', '0af7651916cd43dd8448eb211c80319c'));
    }

    /**
     * @return array<string, mixed>
     */
    private function getErrorBody(string $testCase, ?string $header): array
    {
        $dispatcher = $this->setUpContainer($testCase)->get('event_dispatcher');
        $request = new Request();
        $request->attributes->set(RestRequestHelper::REST_OPTIONS_KEY, new RestRequestOptions());
        if ($header !== null) {
            $request->headers->set('Paysera-Trace-Id', $header);
        }

        $eventClass = class_exists(ExceptionEvent::class)
            ? ExceptionEvent::class
            : GetResponseForExceptionEvent::class
        ;
        $event = new $eventClass(
            $this->kernel,
            $request,
            HttpKernelHelper::getMainRequestConstValue(),
            new NotFoundApiException('Item was not found')
        );

        if ($dispatcher instanceof EventDispatcherInterface) {
            $dispatcher->dispatch($event, KernelEvents::EXCEPTION);
        } else {
            $dispatcher->dispatch(KernelEvents::EXCEPTION, $event);
        }

        return json_decode($event->getResponse()->getContent(), true);
    }
}
