<?php

declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Tests\Functional;

use Paysera\Bundle\ApiBundle\Tests\Functional\Fixtures\FixtureTestBundle\Service\TestHelper;

class FunctionalDocblockOptionsOnAttributeRouteTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        if (!TestHelper::phpAttributeSupportExists()) {
            $this->markTestSkipped('Symfony 6.3 and older load routes through RoutingAnnotationLoader');
        }

        $this->setUpContainer('basic');
    }

    /**
     * @dataProvider requiredPermissionsProvider
     */
    public function testDocblockRequiredPermissionsAreChecked(?string $username, int $expectedStatusCode): void
    {
        $response = $this->handleRequest($this->createRequest(
            'GET',
            '/attributed/docblock/testRequiredPermissions',
            null,
            [],
            $username
        ));

        $this->assertSame($expectedStatusCode, $response->getStatusCode());
    }

    public static function requiredPermissionsProvider(): array
    {
        return [
            'anonymous' => [null, 401],
            'user without ROLE_ADMIN' => ['user', 403],
            'admin' => ['admin', 200],
        ];
    }
}
