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
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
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
    private const UNMATCHED_ROUTE_LOG_MESSAGE = 'No route found';

    private $requestHelper;
    private $errorBuilder;
    private $coreNormalizer;
    private $responseBuilder;
    private $logger;
    private $errorTraceIdEnabled = false;
    private $errorPaths;
    private $unmatchedRouteLoggedBySymfony;

    /**
     * @param string[] $errorPaths
     * @param bool $unmatchedRouteLoggedBySymfony whether a Symfony listener logs the exception before this one runs
     */
    public function __construct(
        RestRequestHelper $requestHelper,
        ErrorBuilderInterface $errorBuilder,
        CoreNormalizer $coreNormalizer,
        ResponseBuilder $responseBuilder,
        ?LoggerInterface $logger = null,
        array $errorPaths = [],
        bool $unmatchedRouteLoggedBySymfony = false
    ) {
        $this->requestHelper = $requestHelper;
        $this->errorBuilder = $errorBuilder;
        $this->coreNormalizer = $coreNormalizer;
        $this->responseBuilder = $responseBuilder;
        $this->logger = $logger ?? new NullLogger();
        $this->errorPaths = $errorPaths;
        $this->unmatchedRouteLoggedBySymfony = $unmatchedRouteLoggedBySymfony;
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
        $response = $this->buildErrorResponse($request, $exception);
        $this->logException($response, $exception);
        $event->setResponse($response);
    }

    /**
     * Ran on kernel.exception event after Symfony's own listener logged the exception, where it has one that does,
     * so that log record stays as it was
     *
     * @param GetResponseForExceptionEvent|ExceptionEvent $event
     * @throws Exception
     */
    public function onUnmatchedRouteException($event)
    {
        if (!$this->isUnmatchedErrorPathRequest($event)) {
            return;
        }

        $exception = $this->getThrowable($event);
        $response = $this->buildErrorResponse($event->getRequest(), $exception);
        if ($exception instanceof MethodNotAllowedHttpException && isset($exception->getHeaders()['Allow'])) {
            $response->headers->set('Allow', $exception->getHeaders()['Allow']);
        }
        if (!$this->unmatchedRouteLoggedBySymfony) {
            $this->logUnmatchedRoute($response, $exception);
        }
        $event->setResponse($response);
    }

    private function buildErrorResponse(Request $request, Throwable $exception): Response
    {
        $error = $this->errorBuilder->createErrorFromException($exception);
        if ($this->errorTraceIdEnabled) {
            $error->setTraceId($this->findTraceId($request));
        }
        $normalizedError = $this->coreNormalizer->normalize($error);

        return $this->responseBuilder->buildResponse(
            $normalizedError,
            $error->getStatusCode() ?? Response::HTTP_BAD_REQUEST
        );
    }

    /**
     * @param GetResponseForExceptionEvent|ExceptionEvent $event
     */
    private function getThrowable($event): Throwable
    {
        if (method_exists($event, 'getThrowable')) {
            return $event->getThrowable();
        }

        return $event->getException();
    }

    /**
     * A main request on one of the error paths that the router could not match to any route (404 or 405)
     *
     * @param GetResponseForExceptionEvent|ExceptionEvent $event
     */
    private function isUnmatchedErrorPathRequest($event): bool
    {
        $isMainRequest = method_exists($event, 'isMainRequest') ? $event->isMainRequest() : $event->isMasterRequest();
        $request = $event->getRequest();

        return $isMainRequest
            && !$request->attributes->has('_route')
            && $this->isRoutingException($this->getThrowable($event))
            && $this->isOnErrorPath($request);
    }

    private function isRoutingException(Throwable $exception): bool
    {
        $previous = $exception->getPrevious();

        return ($exception instanceof NotFoundHttpException && $previous instanceof ResourceNotFoundException)
            || ($exception instanceof MethodNotAllowedHttpException && $previous instanceof MethodNotAllowedException);
    }

    private function isOnErrorPath(Request $request): bool
    {
        $path = rawurldecode($request->getPathInfo());
        foreach ($this->errorPaths as $pattern) {
            if (preg_match('{' . $pattern . '}', $path) === 1) {
                return true;
            }
        }

        return false;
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
        $this->logger->debug('Setting error response', [$response->getContent()]);
        $this->logger->log($this->getLogLevel($response), $exception->getMessage(), ['exception' => $exception]);
    }

    /**
     * The message of a routing exception quotes the request path, so neither it nor the exception is logged
     */
    private function logUnmatchedRoute(Response $response, Throwable $exception)
    {
        $this->logger->debug('Setting error response', [$response->getContent()]);
        $this->logger->log(
            $this->getLogLevel($response),
            self::UNMATCHED_ROUTE_LOG_MESSAGE,
            ['status_code' => $response->getStatusCode(), 'exception_class' => get_class($exception)]
        );
    }

    private function getLogLevel(Response $response): string
    {
        if ($response->getStatusCode() >= 500) {
            return LogLevel::ERROR;
        }
        if ($response->getStatusCode() === 404) {
            return LogLevel::NOTICE;
        }

        return LogLevel::WARNING;
    }
}
