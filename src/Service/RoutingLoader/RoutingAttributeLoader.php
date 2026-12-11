<?php

declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Service\RoutingLoader;

use Paysera\Bundle\ApiBundle\Annotation\RestAnnotationInterface;
use Paysera\Bundle\ApiBundle\Attribute\RestAttributeInterface;
use Paysera\Bundle\ApiBundle\Exception\ConfigurationException;
use Paysera\Bundle\ApiBundle\Service\RestRequestHelper;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Bundle\FrameworkBundle\Routing\AttributeRouteControllerLoader;
use Symfony\Component\Routing\Route;

/**
 * @internal
 */
class RoutingAttributeLoader extends AttributeRouteControllerLoader
{
    /**
     * @var RestRequestHelper
     */
    private $restRequestHelper;

    /**
     * @var RestRequestAnnotationOptionsBuilder
     */
    private $annotationOptionsBuilder;

    /**
     * @var RestRequestAttributeOptionsBuilder
     */
    private $attributeOptionsBuilder;

    /**
     * @var DocblockAnnotationGuard
     */
    private $docblockAnnotationGuard;

    public function setRequestHelper(RestRequestHelper $restRequestHelper)
    {
        $this->restRequestHelper = $restRequestHelper;
    }

    public function setRestRequestAnnotationOptionsBuilder(RestRequestAnnotationOptionsBuilder $annotationOptionsBuilder
    ) {
        $this->annotationOptionsBuilder = $annotationOptionsBuilder;
    }

    public function setRestRequestAttributeOptionsBuilder(RestRequestAttributeOptionsBuilder $attributeOptionsBuilder)
    {
        $this->attributeOptionsBuilder = $attributeOptionsBuilder;
    }

    public function setDocblockAnnotationGuard(DocblockAnnotationGuard $docblockAnnotationGuard)
    {
        $this->docblockAnnotationGuard = $docblockAnnotationGuard;
    }

    /**
     * @throws ConfigurationException
     */
    protected function configureRoute(
        Route $route,
        ReflectionClass $class,
        ReflectionMethod $method,
        object $annot
    ): void {
        parent::configureRoute($route, $class, $method, $annot);

        $annotations = $this->getRestAnnotations($class, $method);
        $attributes = $this->getRestAttributes($class, $method);

        if ($annotations !== [] && $attributes !== []) {
            throw $this->createMixedOptionsException($class, $method);
        }

        if ($annotations !== []) {
            $this->restRequestHelper->setOptionsForRoute(
                $route,
                $this->annotationOptionsBuilder->buildOptions($annotations, $method)
            );
        }

        if ($attributes !== []) {
            $this->restRequestHelper->setOptionsForRoute(
                $route,
                $this->attributeOptionsBuilder->buildOptions($attributes, $method)
            );
        }
    }

    /**
     * @return RestAnnotationInterface[]
     */
    private function getRestAnnotations(ReflectionClass $class, ReflectionMethod $method): array
    {
        if (!isset($this->reader)) {
            $this->docblockAnnotationGuard->failOnDocblockAnnotations($class, $method);

            return [];
        }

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

        return $annotations;
    }

    /**
     * @return RestAttributeInterface[]
     */
    private function getRestAttributes(ReflectionClass $class, ReflectionMethod $method): array
    {
        $attributes = array_merge($class->getAttributes(), $method->getAttributes());

        $restAttributes = [];
        foreach ($attributes as $attribute) {
            if (is_subclass_of($attribute->getName(), RestAttributeInterface::class)) {
                /** @var RestAttributeInterface $instance */
                $instance = $attribute->newInstance();
                $restAttributes[] = $instance;
            }
        }

        return $restAttributes;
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
