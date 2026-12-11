<?php
declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Service\RoutingLoader;

use Paysera\Bundle\ApiBundle\Annotation\RestAnnotationInterface;
use Paysera\Bundle\ApiBundle\Attribute\RestAttributeInterface;
use Paysera\Bundle\ApiBundle\Exception\ConfigurationException;
use Paysera\Bundle\ApiBundle\Service\RestRequestHelper;
use Symfony\Bundle\FrameworkBundle\Routing\AnnotatedRouteControllerLoader;
use Symfony\Component\Routing\Route;
use ReflectionClass;
use ReflectionMethod;

/**
 * @internal
 */
class RoutingAnnotationLoader extends AnnotatedRouteControllerLoader
{
    /**
     * @var RestRequestHelper
     */
    private $restRequestHelper;

    /**
     * @var RestRequestAnnotationOptionsBuilder
     */
    private $restRequestOptionsBuilder;

    public function setRequestHelper(RestRequestHelper $restRequestHelper)
    {
        $this->restRequestHelper = $restRequestHelper;
    }

    public function setRestRequestOptionsBuilder(RestRequestAnnotationOptionsBuilder $restRequestOptionsBuilder)
    {
        $this->restRequestOptionsBuilder = $restRequestOptionsBuilder;
    }

    /**
     * @throws ConfigurationException
     */
    protected function configureRoute(Route $route, ReflectionClass $class, ReflectionMethod $method, $routeAnnotation)
    {
        parent::configureRoute($route, $class, $method, $routeAnnotation);

        $annotations = [];
        foreach ($this->reader->getClassAnnotations($class) as $annotation) {
            if ($annotation instanceof RestAnnotationInterface) {
                $annotations[] = $annotation;
            }
        }

        foreach ($this->reader->getMethodAnnotations($method) as $annotation) {
            if ($annotation instanceof RestAnnotationInterface) {
                $annotations[] = $annotation;
            }
        }

        if (count($annotations) === 0) {
            return;
        }

        if ($this->hasRestAttributes($class, $method)) {
            throw $this->createMixedOptionsException($class, $method);
        }

        $this->restRequestHelper->setOptionsForRoute(
            $route,
            $this->restRequestOptionsBuilder->buildOptions($annotations, $method)
        );
    }

    private function hasRestAttributes(ReflectionClass $class, ReflectionMethod $method): bool
    {
        if (PHP_VERSION_ID < 80000) {
            return false;
        }

        foreach (array_merge($class->getAttributes(), $method->getAttributes()) as $attribute) {
            if (is_subclass_of($attribute->getName(), RestAttributeInterface::class)) {
                return true;
            }
        }

        return false;
    }

    private function createMixedOptionsException(ReflectionClass $class, ReflectionMethod $method): ConfigurationException
    {
        return new ConfigurationException(sprintf(
            '%s::%s() is configured with both docblock annotations and attributes of the bundle, use one of them',
            $class->getName(),
            $method->getName()
        ));
    }
}
