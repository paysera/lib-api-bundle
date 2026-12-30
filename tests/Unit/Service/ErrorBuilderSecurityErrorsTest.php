<?php
declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Tests\Unit\Service;

use Paysera\Bundle\ApiBundle\Service\ErrorBuilder;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationCredentialsNotFoundException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Throwable;

class ErrorBuilderSecurityErrorsTest extends TestCase
{
    private const UNAUTHORIZED_MESSAGE = 'You have not provided any credentials or they are invalid';

    /**
     * Clients such as the mobile applications rely on these answers. A request with a wrong signature fails in the
     * authenticator with the code 999, and its message is shown
     *
     * @dataProvider securityErrorProvider
     */
    public function testSecurityErrorKeepsItsAnswer(
        int $expectedStatusCode,
        string $expectedCode,
        string $expectedMessage,
        Throwable $exception
    ): void {
        $error = $this->createErrorBuilder()->createErrorFromException($exception);

        $this->assertSame($expectedStatusCode, $error->getStatusCode());
        $this->assertSame($expectedCode, $error->getCode());
        $this->assertSame($expectedMessage, $error->getMessage());
    }

    /**
     * @return array<string, array{int, string, string, Throwable}>
     */
    public static function securityErrorProvider(): array
    {
        return [
            'client without rights' => [
                403,
                'forbidden',
                'Access Denied.',
                new AccessDeniedException('Access Denied.'),
            ],
            'wrong signature: message of code 999 is shown' => [
                401,
                'unauthorized',
                'Invalid mac value',
                new class('Invalid mac value', 999) extends AuthenticationException {
                },
            ],
            'timestamp out of range: message of code 999 is shown' => [
                401,
                'unauthorized',
                'Timestamp is too old; server time is 1798450000',
                new class('Timestamp is too old; server time is 1798450000', 999) extends AuthenticationException {
                },
            ],
            'failed authentication with another code, such as an unknown MAC id' => [
                401,
                'unauthorized',
                self::UNAUTHORIZED_MESSAGE,
                new AuthenticationException('Internal detail'),
            ],
            'no token found by the authorization checker' => [
                401,
                'unauthorized',
                'No authorization data found',
                new AuthenticationCredentialsNotFoundException('Internal detail'),
            ],
            'access denied by the application' => [
                403,
                'forbidden',
                'Not from this network',
                new AccessDeniedHttpException('Not from this network'),
            ],
            'unexpected error' => [
                500,
                'internal_server_error',
                'Unexpected internal system error',
                new RuntimeException('Internal detail'),
            ],
        ];
    }

    private function createErrorBuilder(): ErrorBuilder
    {
        $errorBuilder = new ErrorBuilder();
        $errorBuilder->configureError('unauthorized', 401, self::UNAUTHORIZED_MESSAGE);
        $errorBuilder->configureError('forbidden', 403, 'You have no rights to access requested resource');
        $errorBuilder->configureError('internal_server_error', 500, 'Unexpected internal system error');

        return $errorBuilder;
    }
}
