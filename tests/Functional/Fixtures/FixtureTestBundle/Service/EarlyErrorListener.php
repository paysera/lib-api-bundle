<?php
declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Tests\Functional\Fixtures\FixtureTestBundle\Service;

use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

class EarlyErrorListener
{
    public const RATE_LIMITED_PATH = '/config/rate-limited';

    /**
     * Runs on kernel.request before the router, like a rate limiter would
     *
     * @param object $event
     */
    public function onKernelRequest($event)
    {
        if ($event->getRequest()->getPathInfo() === self::RATE_LIMITED_PATH) {
            throw new TooManyRequestsHttpException(30, 'Too many requests');
        }
    }
}
