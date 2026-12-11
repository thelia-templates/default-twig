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

namespace BackOfficeDefaultTwigBundle\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `purchasing_available()`: whether the core carries the suppliers, to offer the purchasing
 * menu only then. `purchasing_has_suppliers()`: whether a first supplier exists, the condition
 * of every purchasing entry and dashboard block but the suppliers themselves.
 */
final class PurchasingExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('purchasing_available', [PurchasingTwigRuntime::class, 'isAvailable']),
            new TwigFunction('purchasing_has_suppliers', [PurchasingTwigRuntime::class, 'hasSuppliers']),
        ];
    }
}
