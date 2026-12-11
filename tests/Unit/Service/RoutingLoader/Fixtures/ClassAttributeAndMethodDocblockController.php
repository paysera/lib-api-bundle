<?php

declare(strict_types=1);

namespace Paysera\Bundle\ApiBundle\Tests\Unit\Service\RoutingLoader\Fixtures;

use Paysera\Bundle\ApiBundle\Annotation\RequiredPermissions;
use Paysera\Bundle\ApiBundle\Attribute\RequiredPermissions as RequiredPermissionsAttribute;
use Symfony\Component\Routing\Annotation\Route;

#[RequiredPermissionsAttribute(permissions: ['ROLE_USER'])]
class ClassAttributeAndMethodDocblockController
{
    /**
     * @RequiredPermissions(permissions={"ROLE_ADMIN"})
     */
    #[Route('/class-attribute-and-method-docblock', methods: ['GET'])]
    public function show(): void
    {
    }
}
