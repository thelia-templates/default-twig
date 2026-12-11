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

namespace BackOfficeDefaultTwigBundle\Service\Purchasing;

use Symfony\Contracts\Service\ResetInterface;
use Thelia\Model\SupplierQuery;

/**
 * Whether the core carries the suppliers, and whether the shop has created one yet. The menu
 * entries and the dashboard blocks of the purchasing screens that come after the suppliers
 * (supplier orders, what to reorder) only show once a first supplier exists: one query per
 * request, forgotten between two requests of a long-running worker.
 */
final class PurchasingSupport implements ResetInterface
{
    private ?bool $hasSuppliers = null;

    public function isAvailable(): bool
    {
        return class_exists(SupplierQuery::class);
    }

    public function hasSuppliers(): bool
    {
        return $this->hasSuppliers ??= $this->isAvailable() && SupplierQuery::create()->exists();
    }

    public function reset(): void
    {
        $this->hasSuppliers = null;
    }
}
