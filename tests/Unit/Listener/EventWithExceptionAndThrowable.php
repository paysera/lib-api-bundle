<?php
declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Tests\Unit\Listener;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Has both accessors, as the exception event of Symfony 4.4 does
 */
class EventWithExceptionAndThrowable
{
    private $request;
    private $exception;
    private $throwable;
    private $response;

    public function __construct(Request $request, Throwable $exception, Throwable $throwable)
    {
        $this->request = $request;
        $this->exception = $exception;
        $this->throwable = $throwable;
    }

    public function getRequest(): Request
    {
        return $this->request;
    }

    public function getException(): Throwable
    {
        return $this->exception;
    }

    public function getThrowable(): Throwable
    {
        return $this->throwable;
    }

    public function setResponse(Response $response)
    {
        $this->response = $response;
    }

    /**
     * @return Response|null
     */
    public function getResponse()
    {
        return $this->response;
    }
}
