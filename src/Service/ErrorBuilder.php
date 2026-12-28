<?php
declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Service;

use Paysera\Component\ObjectWrapper\Exception\InvalidItemException;
use Paysera\Component\Normalization\Exception\InvalidDataException;
use Paysera\Pagination\Exception\InvalidCursorException;
use Paysera\Pagination\Exception\InvalidOrderByException;
use Paysera\Pagination\Exception\TooLargeOffsetException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Security\Core\Exception\AuthenticationCredentialsNotFoundException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Paysera\Bundle\ApiBundle\Entity\Error;
use Paysera\Bundle\ApiBundle\Entity\Violation;
use Paysera\Bundle\ApiBundle\Exception\ApiException;
use Paysera\Bundle\RestBundle\Exception\ApiException as RestBundleApiException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Throwable;

class ErrorBuilder implements ErrorBuilderInterface
{
    /**
     * Error code and message for the status code of an HTTP exception. Without a message here the configured
     * message of the error code is used
     */
    private const CLIENT_ERRORS = [
        Response::HTTP_NOT_ACCEPTABLE => [ApiException::NOT_ACCEPTABLE, null],
        Response::HTTP_CONFLICT => [ApiException::CONFLICT, 'Request conflicts with the current state of the resource'],
        Response::HTTP_GONE => [ApiException::GONE, 'Resource is no longer available'],
        Response::HTTP_PRECONDITION_FAILED => [
            ApiException::PRECONDITION_FAILED,
            'Precondition given in the request failed',
        ],
        Response::HTTP_UNSUPPORTED_MEDIA_TYPE => [
            ApiException::UNSUPPORTED_MEDIA_TYPE,
            'Format of the request content is not supported',
        ],
        Response::HTTP_UNPROCESSABLE_ENTITY => [
            ApiException::UNPROCESSABLE_ENTITY,
            'Request content cannot be processed',
        ],
        Response::HTTP_TOO_MANY_REQUESTS => [ApiException::RATE_LIMIT_EXCEEDED, 'Too many requests'],
    ];

    private $errorConfiguration;

    public function __construct()
    {
        $this->errorConfiguration = [];
    }

    public function configureError(string $errorCode, int $statusCode, string $message)
    {
        $this->errorConfiguration[$errorCode] = [
            'statusCode' => $statusCode,
            'message' => $message,
        ];
    }

    public function createErrorFromException(Throwable $exception): Error
    {
        return $this->fillErrorFields($this->buildErrorFromException($exception));
    }

    private function buildErrorFromException(Throwable $exception): Error
    {
        if ($exception instanceof ApiException) {
            return (new Error())
                ->setCode($exception->getErrorCode())
                ->setMessage($exception->getMessage())
                ->setStatusCode($exception->getStatusCode())
                ->setProperties($exception->getProperties())
                ->setData($exception->getData())
                ->setViolations($exception->getViolations())
            ;
        } elseif ($exception instanceof RestBundleApiException) {
            return $this->buildErrorFromRestBundleException($exception);
        } elseif ($exception instanceof InvalidDataException) {
            return (new Error())
                ->setCode(ApiException::INVALID_PARAMETERS)
                ->setMessage($exception->getMessage())
            ;
        } elseif ($exception instanceof InvalidItemException) {
            return (new Error())
                ->setCode(ApiException::INVALID_PARAMETERS)
                ->setMessage($exception->getMessage())
            ;
        } elseif ($exception instanceof TooLargeOffsetException) {
            return (new Error())
                ->setCode(ApiException::OFFSET_TOO_LARGE)
                ->setMessage($exception->getMessage())
            ;
        } elseif ($exception instanceof InvalidCursorException) {
            return (new Error())
                ->setCode(ApiException::INVALID_CURSOR)
                ->setMessage($exception->getMessage() ?: 'Provided cursor is invalid')
            ;
        } elseif ($exception instanceof InvalidOrderByException) {
            return (new Error())
                ->setCode(ApiException::INVALID_PARAMETERS)
                ->setMessage($exception->getMessage())
            ;
        } elseif ($exception instanceof AuthenticationCredentialsNotFoundException) {
            return (new Error())
                ->setCode(ApiException::UNAUTHORIZED)
                ->setMessage('No authorization data found')
            ;
        } elseif ($exception instanceof AuthenticationException) {
            $error = (new Error())->setCode(ApiException::UNAUTHORIZED);
            if ($exception->getCode() === 999) {
                $error->setMessage($exception->getMessage());
            }
            return $error;
        } elseif ($exception instanceof AccessDeniedException) {
            return (new Error())
                ->setCode(ApiException::FORBIDDEN)
                ->setMessage($exception->getMessage())
            ;
        } elseif ($exception instanceof AccessDeniedHttpException) {
            return (new Error())
                ->setCode(ApiException::FORBIDDEN)
                ->setMessage($exception->getMessage())
            ;
        } elseif ($exception instanceof ResourceNotFoundException || $exception instanceof NotFoundHttpException) {
            return (new Error())
                ->setCode(ApiException::NOT_FOUND)
                ->setMessage('Provided url not found')
            ;
        } elseif ($exception instanceof MethodNotAllowedException) {
            return (new Error())
                ->setCode(ApiException::METHOD_NOT_ALLOWED)
                ->setMessage('Provided method not allowed for this url')
                ->setStatusCode(Response::HTTP_METHOD_NOT_ALLOWED)
            ;
        } elseif ($exception instanceof HttpExceptionInterface && $exception->getStatusCode() < 500) {
            if ($exception->getStatusCode() === Response::HTTP_NOT_FOUND) {
                return (new Error())
                    ->setCode(ApiException::NOT_FOUND)
                    ->setStatusCode($exception->getStatusCode())
                ;
            } elseif ($exception->getStatusCode() === Response::HTTP_METHOD_NOT_ALLOWED) {
                return (new Error())
                    ->setCode(ApiException::METHOD_NOT_ALLOWED)
                    ->setStatusCode($exception->getStatusCode())
                    ->setMessage('Provided method not allowed for this url')
                ;
            } elseif ($exception->getStatusCode() === 401) {
                return (new Error())->setCode(ApiException::UNAUTHORIZED);
            } elseif ($exception->getStatusCode() === 403) {
                return (new Error())->setCode(ApiException::FORBIDDEN);
            } elseif ($exception->getStatusCode() === 400) {
                return (new Error())->setCode(ApiException::INVALID_REQUEST);
            } elseif ($exception->getStatusCode() > 400) {
                return $this->buildClientError($exception->getStatusCode());
            }
        }

        return (new Error())->setCode(ApiException::INTERNAL_SERVER_ERROR)->setStatusCode(500);
    }

    /**
     * paysera/lib-rest-bundle is not required by this bundle. A service that has both can throw its exception
     * in a request handled here.
     */
    private function buildErrorFromRestBundleException(RestBundleApiException $exception): Error
    {
        $violations = [];
        // getViolations() exists since paysera/lib-rest-bundle 3.0
        $restBundleViolations = method_exists($exception, 'getViolations') ? $exception->getViolations() : [];
        foreach ($restBundleViolations ?: [] as $violation) {
            $violations[] = (new Violation())
                ->setField($violation->getField())
                ->setCode($violation->getCode())
                ->setMessage($violation->getMessage())
            ;
        }

        return (new Error())
            ->setCode((string)$exception->getErrorCode())
            ->setMessage($exception->getMessage())
            ->setStatusCode($exception->getStatusCode() ?: null)
            ->setProperties($exception->getProperties())
            ->setData($exception->getData())
            ->setViolations($violations)
        ;
    }

    private function buildClientError(int $statusCode): Error
    {
        [$code, $message] = self::CLIENT_ERRORS[$statusCode] ?? [ApiException::INVALID_REQUEST, null];

        return (new Error())->setCode($code)->setStatusCode($statusCode)->setMessage($message);
    }

    private function fillErrorFields(Error $error): Error
    {
        $configuration = $this->errorConfiguration[$error->getCode()] ?? [];

        if ($error->getStatusCode() === null) {
            $error->setStatusCode($configuration['statusCode'] ?? Response::HTTP_BAD_REQUEST);
        }

        if ($error->getMessage() === null || $error->getMessage() === '') {
            $error->setMessage($configuration['message'] ?? null);
        }

        return $error;
    }
}
