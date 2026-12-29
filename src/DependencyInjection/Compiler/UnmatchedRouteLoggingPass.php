<?php
declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Tells the exception listener whether Symfony logs an exception before the listener answers an unmatched route.
 * Symfony does when its exception listener is registered (by FrameworkBundle since 4.4, by TwigBundle before that)
 * and has the separate logging step, which Symfony 3.4 lacks. Otherwise the bundle writes the log record itself,
 * without the exception and its message.
 * Runs after the optimization passes, so aliases and parent definitions of that listener are already resolved.
 *
 * @internal
 */
class UnmatchedRouteLoggingPass implements CompilerPassInterface
{
    public const LISTENER_ID = 'paysera_api.listener.rest_exception';
    public const ERROR_PATHS_PARAMETER = 'paysera_api.error_paths';
    public const LOGGED_BY_SYMFONY_ARGUMENT = 6;

    private const SYMFONY_EXCEPTION_LISTENER_IDS = ['exception_listener', 'twig.exception_listener'];
    private const SYMFONY_LOGGING_METHOD = 'logKernelException';

    /**
     * @return void
     */
    public function process(ContainerBuilder $container)
    {
        if (!$this->hasErrorPaths($container) || !$container->hasDefinition(self::LISTENER_ID)) {
            return;
        }

        $listener = $container->getDefinition(self::LISTENER_ID);
        if (!array_key_exists(self::LOGGED_BY_SYMFONY_ARGUMENT, $listener->getArguments())) {
            return;
        }

        $listener->replaceArgument(
            self::LOGGED_BY_SYMFONY_ARGUMENT,
            $this->isExceptionLoggedBySymfony($container)
        );
    }

    private function hasErrorPaths(ContainerBuilder $container): bool
    {
        return $container->hasParameter(self::ERROR_PATHS_PARAMETER)
            && count($container->getParameter(self::ERROR_PATHS_PARAMETER)) > 0;
    }

    private function isExceptionLoggedBySymfony(ContainerBuilder $container): bool
    {
        foreach (self::SYMFONY_EXCEPTION_LISTENER_IDS as $listenerId) {
            if (!$container->has($listenerId)) {
                continue;
            }

            $class = $container->getParameterBag()->resolveValue($container->findDefinition($listenerId)->getClass());
            if (is_string($class) && method_exists($class, self::SYMFONY_LOGGING_METHOD)) {
                return true;
            }
        }

        return false;
    }
}
