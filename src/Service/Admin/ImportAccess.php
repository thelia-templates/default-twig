<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */


namespace BackOfficeDefaultTwigBundle\Service\Admin;

use Symfony\Component\HttpFoundation\Response;
use Thelia\Core\Security\AccessManager;
use Thelia\Domain\DataTransfer\Import\ResourceRestrictedImportInterface;
use Thelia\Model\Import;

/**
 * The right an import asks for on top of the right on the imports: an import that writes the data
 * of a resource of its own (the supplier references and prices) is listed and opened only by an
 * administrator who holds that resource, like the exports of such data; running it needs the update right.
 */
final readonly class ImportAccess
{
    public function __construct(
        private AdminAccessChecker $access,
    ) {
    }

    /**
     * Read from the class without building the import; null for an import the right on the imports covers,
     * or on a core without the interface.
     */
    public function requiredResource(Import $import): ?string
    {
        $class = ltrim((string) $import->getHandleClass(), '\\');

        if (!interface_exists(ResourceRestrictedImportInterface::class) || !is_subclass_of($class, ResourceRestrictedImportInterface::class)) {
            return null;
        }

        /** @var ResourceRestrictedImportInterface $handler */
        $handler = new $class();

        return $handler->requiredResource();
    }

    /**
     * The refusal an administrator gets for an import of a resource they do not hold, null when it is open to them.
     */
    public function check(Import $import, string $access = AccessManager::VIEW): ?Response
    {
        $resource = $this->requiredResource($import);

        return null === $resource ? null : $this->access->check($resource, [], $access);
    }

    public function mayView(Import $import): bool
    {
        $resource = $this->requiredResource($import);

        return null === $resource || $this->access->canView($resource);
    }

    public function mayRun(Import $import): bool
    {
        $resource = $this->requiredResource($import);

        return null === $resource || $this->access->can($resource, AccessManager::UPDATE);
    }
}
