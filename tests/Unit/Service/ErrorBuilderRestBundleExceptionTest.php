<?php
declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Tests\Unit\Service;

use Paysera\Bundle\ApiBundle\Entity\Violation;
use Paysera\Bundle\ApiBundle\Service\ErrorBuilder;
use Paysera\Bundle\RestBundle\Exception\ApiException as RestBundleApiException;
use Paysera\Component\Serializer\Entity\Violation as SerializerViolation;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Fixtures/rest_bundle_classes.php';

class ErrorBuilderRestBundleExceptionTest extends TestCase
{
    public function testApiExceptionOfRestBundleKeepsItsFields(): void
    {
        $exception = new RestBundleApiException(
            'forbidden',
            'Contact collection is not allowed',
            403,
            null,
            ['reason' => 'limit'],
            ['limit' => 10]
        );

        $error = $this->createErrorBuilder()->createErrorFromException($exception);

        $this->assertSame(403, $error->getStatusCode());
        $this->assertSame('forbidden', $error->getCode());
        $this->assertSame('Contact collection is not allowed', $error->getMessage());
        $this->assertSame(['reason' => 'limit'], $error->getProperties());
        $this->assertSame(['limit' => 10], $error->getData());
        $this->assertSame([], $error->getViolations());
    }

    public function testApiExceptionOfRestBundleWithoutStatusCodeTakesTheConfiguredOne(): void
    {
        $exception = new RestBundleApiException('not_found');

        $error = $this->createErrorBuilder()->createErrorFromException($exception);

        $this->assertSame(404, $error->getStatusCode());
        $this->assertSame('not_found', $error->getCode());
        $this->assertSame('Resource was not found', $error->getMessage());
    }

    public function testApiExceptionOfRestBundleWithUnknownCodeAndNoStatusCodeIsBadRequest(): void
    {
        $exception = new RestBundleApiException('account_closed', 'Account is closed');

        $error = $this->createErrorBuilder()->createErrorFromException($exception);

        $this->assertSame(400, $error->getStatusCode());
        $this->assertSame('account_closed', $error->getCode());
        $this->assertSame('Account is closed', $error->getMessage());
    }

    /**
     * A MAC authentication library can be set to answer a timestamp out of range with this exception
     */
    public function testInvalidTimestampOfSignedRequestKeepsItsAnswer(): void
    {
        $exception = new RestBundleApiException(
            'invalid_timestamp',
            'Timestamp is too old; server time is 1798450000',
            401
        );

        $error = $this->createErrorBuilder()->createErrorFromException($exception);

        $this->assertSame(401, $error->getStatusCode());
        $this->assertSame('invalid_timestamp', $error->getCode());
        $this->assertSame('Timestamp is too old; server time is 1798450000', $error->getMessage());
    }

    public function testViolationsOfRestBundleAreConverted(): void
    {
        $violation = (new SerializerViolation())
            ->setField('amount')
            ->setCode('is_blank')
            ->setMessage('This value should not be blank')
        ;
        $exception = new RestBundleApiException(
            'invalid_parameters',
            'Some fields are invalid',
            400,
            null,
            null,
            null,
            [$violation]
        );

        $error = $this->createErrorBuilder()->createErrorFromException($exception);

        $this->assertCount(1, $error->getViolations());
        $converted = $error->getViolations()[0];
        $this->assertInstanceOf(Violation::class, $converted);
        $this->assertSame('amount', $converted->getField());
        $this->assertSame('is_blank', $converted->getCode());
        $this->assertSame('This value should not be blank', $converted->getMessage());
    }

    private function createErrorBuilder(): ErrorBuilder
    {
        $errorBuilder = new ErrorBuilder();
        $errorBuilder->configureError('not_found', 404, 'Resource was not found');
        $errorBuilder->configureError('internal_server_error', 500, 'Unexpected internal system error');

        return $errorBuilder;
    }
}
