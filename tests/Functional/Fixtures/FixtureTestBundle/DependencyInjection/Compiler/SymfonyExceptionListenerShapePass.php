<?php
declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Tests\Functional\Fixtures\FixtureTestBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Gives Symfony's exception listener the shape an application could give it: defined from a parent, or removed
 */
class SymfonyExceptionListenerShapePass implements CompilerPassInterface
{
    public const SHAPE_PARAMETER = 'fixture.symfony_exception_listener_shape';
    public const SHAPE_CHILD = 'child';
    public const SHAPE_REMOVED = 'removed';

    private const LISTENER_IDS = ['exception_listener', 'twig.exception_listener'];

    private $shape;

    public function __construct(string $shape)
    {
        $this->shape = $shape;
    }

    /**
     * @return void
     */
    public function process(ContainerBuilder $container)
    {
        if (
            !$container->hasParameter(self::SHAPE_PARAMETER)
            || $container->getParameter(self::SHAPE_PARAMETER) !== $this->shape
        ) {
            return;
        }

        foreach (self::LISTENER_IDS as $listenerId) {
            if (!$container->hasDefinition($listenerId)) {
                continue;
            }

            if ($this->shape === self::SHAPE_REMOVED) {
                $container->removeDefinition($listenerId);
            } else {
                $this->defineFromParent($container, $listenerId);
            }
        }
    }

    private function defineFromParent(ContainerBuilder $container, string $listenerId): void
    {
        $parentId = 'fixture.parent_of.' . $listenerId;
        $parent = $container->getDefinition($listenerId);
        $tags = $parent->getTags();
        $container->setDefinition($parentId, $parent->clearTags()->setAbstract(true));
        $container->setDefinition($listenerId, (new ChildDefinition($parentId))->setTags($tags));
    }
}
