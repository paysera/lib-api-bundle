<?php
declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Listener;

use Paysera\Bundle\ApiBundle\Service\ResponseBuilder;
use Paysera\Bundle\ApiBundle\Service\RestRequestHelper;
use Paysera\Component\Normalization\CoreNormalizer;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\GetResponseForExceptionEvent;
use Psr\Log\LoggerInterface;
use Exception;
use Paysera\Bundle\ApiBundle\Service\ErrorBuilderInterface;
use Throwable;

/**
 * @internal
 */
class RestExceptionListener
{
    private const TRACE_ID_HEADER = 'Paysera-Trace-Id';
    private const TRACE_ID_MAX_LENGTH = 200;
    private const TRACE_ID_PATTERN = '/^[A-Za-z0-9._-]+\z/';

    private $requestHelper;
    private $errorBuilder;
    private $coreNormalizer;
    private $responseBuilder;
    private $logger;
    private $errorTraceIdEnabled = false;

    public function __construct(
        RestRequestHelper $requestHelper,
        ErrorBuilderInterface $errorBuilder,
        CoreNormalizer $coreNormalizer,
        ResponseBuilder $responseBuilder,
        ?LoggerInterface $logger = null
    ) {
        $this->requestHelper = $requestHelper;
        $this->errorBuilder = $errorBuilder;
        $this->coreNormalizer = $coreNormalizer;
        $this->responseBuilder = $responseBuilder;
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * When enabled, the error response has the trace_id field with the value of the Paysera-Trace-Id header
     * of the request
     */
    public function setErrorTraceIdEnabled(bool $errorTraceIdEnabled): void
    {
        $this->errorTraceIdEnabled = $errorTraceIdEnabled;
    }

    /**
     * Ran on kernel.exception event
     *
     * Both events are typecasted as one is deprecated from 4.3, but another not available before this version
     * @param GetResponseForExceptionEvent|ExceptionEvent $event
     * @throws Exception
     */
    public function onKernelException($event)
    {
        $request = $event->getRequest();

        if (!$this->requestHelper->isRestRequest($request)) {
            return;
        }

        if (method_exists($event, 'getException')) {
            $exception = $event->getException();
        } else {
            $exception = $event->getThrowable();
        }
        $error = $this->errorBuilder->createErrorFromException($exception);
        if ($this->errorTraceIdEnabled) {
            $error->setTraceId($this->findTraceId($request));
        }
        $normalizedError = $this->coreNormalizer->normalize($error);

        $response = $this->responseBuilder->buildResponse(
            $normalizedError,
            $error->getStatusCode() ?? Response::HTTP_BAD_REQUEST
        );

        $this->logException($response, $exception);

        $event->setResponse($response);
    }

    /**
     * The value is accepted by the rule of TraceIdProvider of paysera/lib-logging-extra-bundle
     */
    private function findTraceId(Request $request): ?string
    {
        $traceId = $request->headers->get(self::TRACE_ID_HEADER);
        if (!is_string($traceId) || $traceId === '' || strlen($traceId) > self::TRACE_ID_MAX_LENGTH) {
            return null;
        }

        return preg_match(self::TRACE_ID_PATTERN, $traceId) === 1 ? $traceId : null;
    }

    private function logException(Response $response, Throwable $exception)
    {
        if ($response->getStatusCode() >= 500) {
            $level = LogLevel::ERROR;
        } elseif ($response->getStatusCode() === 404) {
            $level = LogLevel::NOTICE;
        } else {
            $level = LogLevel::WARNING;
        }

        $this->logger->debug('Setting error response', [$response->getContent()]);
        $this->logger->log($level, $exception->getMessage(), ['exception' => $exception]);
    }
}
