<?php
declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Tests\Functional;

use Paysera\Bundle\ApiBundle\Tests\Functional\Fixtures\FixtureTestBundle\Service\EarlyErrorListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;

class FunctionalErrorPathsTest extends FunctionalTestCase
{
    /**
     * @dataProvider unmatchedApiRequestProvider
     */
    public function testUnmatchedRequestOnErrorPathGetsApiError(
        Response $expectedResponse,
        Request $request,
        ?string $expectedAllowHeader = null
    ): void {
        $this->setUpContainer('error_paths');

        $response = $this->handleRequest($request);

        $this->assertSame($expectedResponse->getStatusCode(), $response->getStatusCode());
        $this->assertSame($expectedResponse->getContent(), $response->getContent());
        $this->assertSame('application/json', $response->headers->get('Content-Type'));
        $this->assertSame($expectedAllowHeader, $response->headers->get('Allow'));
    }

    /**
     * @return array<string, array{0: Response, 1: Request, 2?: string}>
     */
    public function unmatchedApiRequestProvider(): array
    {
        $notFound = $this->createJsonResponse([
            'error' => 'not_found',
            'error_description' => 'Provided url not found',
        ], 404);

        return [
            'unknown path' => [$notFound, $this->createRequest('GET', '/config/unknown-path')],
            'unknown percent-encoded path' => [$notFound, $this->createRequest('GET', '/%63onfig/unknown-path')],
            'wrong method' => [
                $this->createJsonResponse([
                    'error' => 'method_not_allowed',
                    'error_description' => 'Provided method not allowed for this url',
                ], 405),
                $this->createRequest('GET', '/config/post-only'),
                'POST',
            ],
        ];
    }

    /**
     * @dataProvider unmatchedRequestWithTraceIdProvider
     * @param array<string, string> $expectedBody
     */
    public function testUnmatchedRequestOnErrorPathHasTraceIdOnlyWhenEnabled(
        string $config,
        string $uri,
        array $expectedBody
    ): void {
        $this->setUpContainer($config);

        $response = $this->handleRequest($this->createRequest('GET', $uri, null, [
            'Paysera-Trace-Id' => '0af7651916cd43dd8448eb211c80319c',
        ]));

        $this->assertSame($expectedBody, json_decode((string)$response->getContent(), true));
    }

    /**
     * @return array<string, array{string, string, array<string, string>}>
     */
    public function unmatchedRequestWithTraceIdProvider(): array
    {
        $notFound = ['error' => 'not_found', 'error_description' => 'Provided url not found'];
        $methodNotAllowed = [
            'error' => 'method_not_allowed',
            'error_description' => 'Provided method not allowed for this url',
        ];
        $traceId = ['trace_id' => '0af7651916cd43dd8448eb211c80319c'];

        return [
            'unknown path, trace id enabled' => [
                'error_paths_trace_id',
                '/config/unknown-path',
                $notFound + $traceId,
            ],
            'wrong method, trace id enabled' => [
                'error_paths_trace_id',
                '/config/post-only',
                $methodNotAllowed + $traceId,
            ],
            'unknown path, trace id not enabled' => ['error_paths', '/config/unknown-path', $notFound],
        ];
    }

    /**
     * @dataProvider unmatchedRequestLogProvider
     */
    public function testUnmatchedRequestIsLoggedOnce(
        string $config,
        string $uri,
        bool $symfonyCouldLog,
        string $recordOfTheBundle
    ): void {
        $this->setUpContainer($config);

        $this->handleRequest($this->createRequest('GET', $uri));

        $log = (string)file_get_contents($this->kernel->getCacheDir() . '/error_paths.log');
        $records = array_values(array_filter(explode("\n", $log), function (string $record): bool {
            return strpos($record, 'No route found') !== false;
        }));
        $this->assertCount(1, $records, $log);
        if ($symfonyCouldLog && $this->symfonyLogsBeforeRendering()) {
            $this->assertStringContainsString('[error] Uncaught PHP Exception', $records[0]);
        } else {
            $this->assertStringEndsWith($recordOfTheBundle, $records[0]);
        }
    }

    /**
     * @return array<string, array{string, string, bool, string}>
     */
    public function unmatchedRequestLogProvider(): array
    {
        return [
            'unknown path' => ['error_paths', '/config/unknown-path', true, '[notice] No route found'],
            'wrong method' => ['error_paths', '/config/post-only', true, '[warning] No route found'],
            'Symfony listener defined from a parent' => [
                'error_paths_child_listener',
                '/config/unknown-path',
                true,
                '[notice] No route found',
            ],
            'Symfony listener removed by the application' => [
                'error_paths_removed_listener',
                '/config/unknown-path',
                false,
                '[notice] No route found',
            ],
            'Symfony listener removed, wrong method' => [
                'error_paths_removed_listener',
                '/config/post-only',
                false,
                '[warning] No route found',
            ],
        ];
    }

    /**
     * FrameworkBundle registers the exception listener with the separate logging step since Symfony 4.4;
     * before that only TwigBundle registered a listener, and the test kernel has no TwigBundle
     */
    private function symfonyLogsBeforeRendering(): bool
    {
        return Kernel::VERSION_ID >= 40400;
    }

    /**
     * @dataProvider requestLeftToSymfonyProvider
     */
    public function testRequestIsLeftToSymfony(string $config, string $uri, int $expectedStatusCode): void
    {
        $this->setUpContainer($config);

        $response = $this->handleRequest($this->createRequest('GET', $uri));

        $this->assertSame($expectedStatusCode, $response->getStatusCode());
        $this->assertNotSame('application/json', $response->headers->get('Content-Type'));
        $this->assertArrayNotHasKey('error', (array)json_decode((string)$response->getContent(), true));
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public function requestLeftToSymfonyProvider(): array
    {
        return [
            'unknown path outside error paths' => ['error_paths', '/unknown-path', 404],
            'error from a matched route without REST configuration' => ['error_paths', '/config/conflict', 409],
            'error thrown before routing' => ['error_paths', EarlyErrorListener::RATE_LIMITED_PATH, 429],
            'unknown path without error paths configured' => ['basic', '/config/unknown-path', 404],
        ];
    }
}
