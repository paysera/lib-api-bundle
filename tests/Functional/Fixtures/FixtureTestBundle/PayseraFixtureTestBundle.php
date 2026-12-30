<?php
declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Tests\Functional\Fixtures\FixtureTestBundle;

use Paysera\Bundle\ApiBundle\Tests\Functional\Fixtures\FixtureTestBundle\DependencyInjection\Compiler\{
    SymfonyExceptionListenerShapePass
};
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

class PayseraFixtureTestBundle extends Bundle
{
    private const BEFORE_PASSES_OF_OTHER_BUNDLES = 10;
    private const AFTER_PASSES_OF_OTHER_BUNDLES = -10;

    /**
     * @return void
     */
    public function build(ContainerBuilder $container)
    {
        parent::build($container);

        $container->addCompilerPass(
            new SymfonyExceptionListenerShapePass(SymfonyExceptionListenerShapePass::SHAPE_CHILD),
            PassConfig::TYPE_BEFORE_OPTIMIZATION,
            self::BEFORE_PASSES_OF_OTHER_BUNDLES
        );
        $container->addCompilerPass(
            new SymfonyExceptionListenerShapePass(SymfonyExceptionListenerShapePass::SHAPE_REMOVED),
            PassConfig::TYPE_BEFORE_OPTIMIZATION,
            self::AFTER_PASSES_OF_OTHER_BUNDLES
        );
    }
}
