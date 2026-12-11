<?php

declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Tests\Unit\Service\RoutingLoader;

use Doctrine\Common\Annotations\AnnotationReader;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryTestCase;
use Paysera\Bundle\ApiBundle\Entity\RestRequestOptions;
use Paysera\Bundle\ApiBundle\Exception\ConfigurationException;
use Paysera\Bundle\ApiBundle\Service\RestRequestHelper;
use Paysera\Bundle\ApiBundle\Service\RestRequestOptionsRegistry;
use Paysera\Bundle\ApiBundle\Service\RestRequestOptionsValidator;
use Paysera\Bundle\ApiBundle\Service\RoutingLoader\RestRequestAnnotationOptionsBuilder;
use Paysera\Bundle\ApiBundle\Service\RoutingLoader\RoutingAnnotationLoader;
use Paysera\Bundle\ApiBundle\Tests\Unit\Service\RoutingLoader\Fixtures\ClassAttributeAndMethodDocblockController;
use Paysera\Bundle\ApiBundle\Tests\Unit\Service\RoutingLoader\Fixtures\NativeRouteDocblockOptionsController;
use Paysera\Bundle\ApiBundle\Tests\Unit\Service\RoutingLoader\Fixtures\NativeRouteMixedOptionsController;
use ReflectionClass;
use Symfony\Bundle\FrameworkBundle\Routing\AttributeRouteControllerLoader;
use Symfony\Component\Routing\Annotation\Route;

class RoutingAnnotationLoaderTest extends MockeryTestCase
{
    private const MIXED = '%s::%s() is configured with both docblock annotations and attributes of the bundle,'
        . ' use one of them';

    protected function setUp(): void
    {
        if (PHP_VERSION_ID < 80000) {
            $this->markTestSkipped('PHP 7 has no attributes');
        }

        if (class_exists(AttributeRouteControllerLoader::class)) {
            $this->markTestSkipped('Symfony 6.4 and later load routes through RoutingAttributeLoader');
        }

        if ((new ReflectionClass(Route::class))->getAttributes() === []) {
            $this->markTestSkipped('Symfony 5.1 and older read no #[Route] attributes');
        }
    }

    public function testLoadAppliesDocblockAnnotations(): void
    {
        $routes = $this->createLoader()->load(NativeRouteDocblockOptionsController::class)->all();

        $this->assertCount(1, $routes);
        $this->assertEquals(
            (new RestRequestOptions())->setRequiredPermissions(['ROLE_ADMIN']),
            unserialize(reset($routes)->getDefault(RestRequestHelper::SERIALIZED_REST_OPTIONS_KEY))
        );
    }

    /**
     * @dataProvider mixedProvider
     */
    public function testLoadFailsOnDocblockAnnotationsAndAttributes(string $controller, string $method): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage(sprintf(self::MIXED, $controller, $method));

        $this->createLoader()->load($controller);
    }

    public static function mixedProvider(): array
    {
        return [
            'both on the action' => [NativeRouteMixedOptionsController::class, 'update'],
            'attribute on the class, docblock annotation on the action' => [
                ClassAttributeAndMethodDocblockController::class,
                'show',
            ],
        ];
    }

    private function createLoader(): RoutingAnnotationLoader
    {
        $loader = new RoutingAnnotationLoader(new AnnotationReader());
        $loader->setRequestHelper(new RestRequestHelper(new RestRequestOptionsRegistry()));
        $loader->setRestRequestOptionsBuilder(
            new RestRequestAnnotationOptionsBuilder(Mockery::spy(RestRequestOptionsValidator::class))
        );

        return $loader;
    }
}
