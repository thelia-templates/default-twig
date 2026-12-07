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

namespace BackOfficeDefaultTwigBundle\Service\Product;

use Thelia\Core\Event\ProductSaleElement\ProductSaleElementUpdateEvent;
use Thelia\Model\ProductSaleElements;

/**
 * Whether the core of the shop knows the purchase price of a combination (3.5.0). A shop on an
 * older core is shown no field for it and saves nothing of it, instead of failing on a missing method.
 */
final class PurchasePriceContext
{
    public static function coreHasPurchasePrice(): bool
    {
        // Always true on a core from 3.5.0: the theme still runs on one without it.
        return method_exists(ProductSaleElementUpdateEvent::class, 'setPurchasePrice') // @phpstan-ignore function.alreadyNarrowedType
            && method_exists(ProductSaleElements::class, 'getPurchasePrice'); // @phpstan-ignore function.alreadyNarrowedType
    }

    /**
     * The purchase price as the field shows it: the stored decimal without its trailing zeros
     * (12.500000 reads 12.5), null when it was never entered. A cost of 0 stays "0".
     */
    public static function shown(ProductSaleElements $pse): ?string
    {
        if (!self::coreHasPurchasePrice()) {
            return null;
        }

        $stored = $pse->getPurchasePrice(); // @phpstan-ignore method.notFound
        if (null === $stored) {
            return null;
        }

        $stored = (string) $stored;

        return str_contains($stored, '.') ? rtrim(rtrim($stored, '0'), '.') : $stored;
    }
}
