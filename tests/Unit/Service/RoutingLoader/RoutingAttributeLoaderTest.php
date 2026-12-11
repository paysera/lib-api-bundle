<?php

declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Tests\Unit\Service\RoutingLoader;

use Doctrine\Common\Annotations\AnnotationReader;
use Doctrine\Common\Annotations\Reader;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryTestCase;
use Paysera\Bundle\ApiBundle\Entity\RestRequestOptions;
use Paysera\Bundle\ApiBundle\Exception\ConfigurationException;
use Paysera\Bundle\ApiBundle\Service\RestRequestHelper;
use Paysera\Bundle\ApiBundle\Service\RestRequestOptionsRegistry;
use Paysera\Bundle\ApiBundle\Service\RestRequestOptionsValidator;
use Paysera\Bundle\ApiBundle\Service\RoutingLoader\DocblockAnnotationGuard;
use Paysera\Bundle\ApiBundle\Service\RoutingLoader\RestRequestAnnotationOptionsBuilder;
use Paysera\Bundle\ApiBundle\Service\RoutingLoader\RestRequestAttributeOptionsBuilder;
use Paysera\Bundle\ApiBundle\Service\RoutingLoader\RoutingAttributeLoader;
use Paysera\Bundle\ApiBundle\Tests\Unit\Service\RoutingLoader\Fixtures\AttributeOptionsController;
use Paysera\Bundle\ApiBundle\Tests\Unit\Service\RoutingLoader\Fixtures\ClassAttributeAndMethodDocblockController;
use Paysera\Bundle\ApiBundle\Tests\Unit\Service\RoutingLoader\Fixtures\ClassDocblockAndMethodAttributeController;
use Paysera\Bundle\ApiBundle\Tests\Unit\Service\RoutingLoader\Fixtures\DocblockOptionsOnAttributeRouteController;
use Paysera\Bundle\ApiBundle\Tests\Unit\Service\RoutingLoader\Fixtures\NativeRouteMixedOptionsController;
use ReflectionClass;
use Symfony\Bundle\FrameworkBundle\Routing\AttributeRouteControllerLoader;

class RoutingAttributeLoaderTest extends MockeryTestCase
{
    private const NOT_READ = ', but docblock annotations of the bundle are not read here, because Symfony passes no'
        . ' annotation reader to the route loader; use the attributes of the bundle instead';
    private const MIXED = '%s::%s() is configured with both docblock annotations and attributes of the bundle,'
        . ' use one of them';

    protected function setUp(): void
    {
        if (!class_exists(AttributeRouteControllerLoader::class)) {
            $this->markTestSkipped('Symfony 6.3 and older load routes through RoutingAnnotationLoader');
        }
    }

    /**
     * @dataProvider optionsProvider
     */
    public function testLoadAppliesOptions(string $controller, ?Reader $reader): void
    {
        $routes = $this->createLoader($reader)->load($controller)->all();

        $this->assertCount(1, $routes);
        $this->assertEquals(
            (new RestRequestOptions())->setRequiredPermissions(['ROLE_ADMIN']),
            unserialize(reset($routes)->getDefault(RestRequestHelper::SERIALIZED_REST_OPTIONS_KEY))
        );
    }

    public static function optionsProvider(): array
    {
        return [
            'attributes with an annotation reader' => [AttributeOptionsController::class, new AnnotationReader()],
            'attributes without an annotation reader' => [AttributeOptionsController::class, null],
            'docblock annotations with an annotation reader' => [
                DocblockOptionsOnAttributeRouteController::class,
                new AnnotationReader(),
            ],
        ];
    }

    /**
     * @dataProvider failureProvider
     */
    public function testLoadFails(string $controller, ?Reader $reader, string $expectedMessage): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage($expectedMessage);

        $this->createLoader($reader)->load($controller);
    }

    public static function failureProvider(): array
    {
        return [
            'docblock annotations without an annotation reader' => [
                DocblockOptionsOnAttributeRouteController::class,
                null,
                sprintf(
                    '%s::show(): %s imports Paysera\Bundle\ApiBundle\Annotation\RequiredPermissions%s',
                    DocblockOptionsOnAttributeRouteController::class,
                    (new ReflectionClass(DocblockOptionsOnAttributeRouteController::class))->getFileName(),
                    self::NOT_READ
                ),
            ],
            'docblock annotations and attributes on the action' => [
                NativeRouteMixedOptionsController::class,
                new AnnotationReader(),
                sprintf(self::MIXED, NativeRouteMixedOptionsController::class, 'update'),
            ],
            'docblock annotation on the class, attribute on the action' => [
                ClassDocblockAndMethodAttributeController::class,
                new AnnotationReader(),
                sprintf(self::MIXED, ClassDocblockAndMethodAttributeController::class, 'update'),
            ],
            'attribute on the class, docblock annotation on the action' => [
                ClassAttributeAndMethodDocblockController::class,
                new AnnotationReader(),
                sprintf(self::MIXED, ClassAttributeAndMethodDocblockController::class, 'show'),
            ],
        ];
    }

    private function createLoader(?Reader $reader): RoutingAttributeLoader
    {
        $loader = $reader === null ? new RoutingAttributeLoader() : new RoutingAttributeLoader($reader);
        $loader->setRequestHelper(new RestRequestHelper(new RestRequestOptionsRegistry()));
        $loader->setRestRequestAnnotationOptionsBuilder(
            new RestRequestAnnotationOptionsBuilder(Mockery::spy(RestRequestOptionsValidator::class))
        );
        $loader->setRestRequestAttributeOptionsBuilder(
            new RestRequestAttributeOptionsBuilder(Mockery::spy(RestRequestOptionsValidator::class))
        );
        $loader->setDocblockAnnotationGuard(new DocblockAnnotationGuard());

        return $loader;
    }
}
