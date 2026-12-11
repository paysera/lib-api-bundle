<?php

declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Tests\Functional;

use Paysera\Bundle\ApiBundle\Exception\ConfigurationException;
use Paysera\Bundle\ApiBundle\Tests\Functional\Fixtures\FixtureTestBundle\Controller\Docblock\AttributedDocblockOptionsController;
use Paysera\Bundle\ApiBundle\Tests\Functional\Fixtures\FixtureTestBundle\Service\TestHelper;
use ReflectionClass;
use Throwable;

class FunctionalAnnotationsDisabledTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        if (!TestHelper::phpAttributeSupportExists()) {
            $this->markTestSkipped('Symfony 6.3 and older fail on their own without an annotation reader');
        }

        $this->setUpContainer('annotations_disabled');
    }

    public function testRoutesWithDocblockAnnotationsFailToLoad(): void
    {
        $exception = null;
        try {
            $this->kernel->getContainer()->get('router')->getRouteCollection();
        } catch (Throwable $thrown) {
            $exception = $thrown;
        }

        while ($exception !== null && !$exception instanceof ConfigurationException) {
            $exception = $exception->getPrevious();
        }
        $this->assertInstanceOf(ConfigurationException::class, $exception);
        $this->assertSame(
            sprintf(
                '%s::testRequiredPermissions(): %s imports Paysera\Bundle\ApiBundle\Annotation\RequiredPermissions, but'
                . ' docblock annotations of the bundle are not read here, because Symfony passes no annotation reader'
                . ' to the route loader; use the attributes of the bundle instead',
                AttributedDocblockOptionsController::class,
                (new ReflectionClass(AttributedDocblockOptionsController::class))->getFileName()
            ),
            $exception->getMessage()
        );
    }
}
