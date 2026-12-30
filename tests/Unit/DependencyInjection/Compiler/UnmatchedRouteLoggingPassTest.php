<?php
declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Tests\Unit\DependencyInjection\Compiler;

use Paysera\Bundle\ApiBundle\DependencyInjection\Compiler\UnmatchedRouteLoggingPass;
use Paysera\Bundle\ApiBundle\Listener\RestExceptionListener;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

class UnmatchedRouteLoggingPassTest extends TestCase
{
    private const LISTENER_ARGUMENTS = [null, null, null, null, null, [], false];

    /**
     * @dataProvider symfonyListenerProvider
     *
     * @param array<string, string|null> $symfonyListenerClasses
     * @param array<string, string> $aliases
     * @param string[] $errorPaths
     */
    public function testProcess(
        bool $expectedLoggedBySymfony,
        array $symfonyListenerClasses,
        array $aliases = [],
        array $errorPaths = ['^/rest/']
    ): void {
        $container = $this->createContainer($errorPaths, self::LISTENER_ARGUMENTS);
        $container->setParameter('listener.class', ListenerWithLoggingStep::class);
        foreach ($symfonyListenerClasses as $id => $class) {
            $container->setDefinition($id, new Definition($class));
        }
        foreach ($aliases as $alias => $id) {
            $container->setAlias($alias, $id);
        }

        (new UnmatchedRouteLoggingPass())->process($container);

        $this->assertSame(
            $expectedLoggedBySymfony,
            $container
                ->getDefinition(UnmatchedRouteLoggingPass::LISTENER_ID)
                ->getArgument(UnmatchedRouteLoggingPass::LOGGED_BY_SYMFONY_ARGUMENT)
        );
    }

    /**
     * @return array<string, array{0: bool, 1: array<string, string|null>, 2?: array<string, string>, 3?: string[]}>
     */
    public function symfonyListenerProvider(): array
    {
        return [
            'no Symfony exception listener' => [false, []],
            'FrameworkBundle listener with the logging step' => [
                true,
                ['exception_listener' => ListenerWithLoggingStep::class],
            ],
            'TwigBundle listener with the logging step, class given as a parameter' => [
                true,
                ['twig.exception_listener' => '%listener.class%'],
            ],
            'listener given as an alias of another service' => [
                true,
                ['app.error_listener' => ListenerWithLoggingStep::class],
                ['exception_listener' => 'app.error_listener'],
            ],
            'TwigBundle listener without the logging step' => [false, ['twig.exception_listener' => stdClass::class]],
            'listener definition without a class' => [false, ['exception_listener' => null]],
            'another service with the logging step' => [false, ['app.listener' => ListenerWithLoggingStep::class]],
            'no error paths configured' => [
                false,
                ['exception_listener' => ListenerWithLoggingStep::class],
                [],
                [],
            ],
        ];
    }

    public function testProcessLeavesListenerRedefinedWithFewerArguments(): void
    {
        $container = $this->createContainer(['^/rest/'], [null, null, null, null]);
        $container->setDefinition('exception_listener', new Definition(ListenerWithLoggingStep::class));

        (new UnmatchedRouteLoggingPass())->process($container);

        $this->assertSame(
            [null, null, null, null],
            $container->getDefinition(UnmatchedRouteLoggingPass::LISTENER_ID)->getArguments()
        );
    }

    public function testProcessWithoutTheBundleListener(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter(UnmatchedRouteLoggingPass::ERROR_PATHS_PARAMETER, ['^/rest/']);

        (new UnmatchedRouteLoggingPass())->process($container);

        $this->assertFalse($container->hasDefinition(UnmatchedRouteLoggingPass::LISTENER_ID));
    }

    /**
     * @param string[] $errorPaths
     * @param array<int, mixed> $listenerArguments
     */
    private function createContainer(array $errorPaths, array $listenerArguments): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter(UnmatchedRouteLoggingPass::ERROR_PATHS_PARAMETER, $errorPaths);
        $container->setDefinition(
            UnmatchedRouteLoggingPass::LISTENER_ID,
            new Definition(RestExceptionListener::class, $listenerArguments)
        );

        return $container;
    }
}
