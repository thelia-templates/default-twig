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

use BackOfficeDefaultTwigBundle\Service\Bundle\BundleCore;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Thelia\Domain\Pricing\CurrencyConverter;
use Thelia\Domain\Purchasing\Cost\ReferenceCostProvider;
use Thelia\Domain\Purchasing\Enum\PriceMode;
use Thelia\Domain\Purchasing\Exception\InvalidPriceTargetException;
use Thelia\Domain\Purchasing\Margin\BulkPriceFromCost;
use Thelia\Domain\Purchasing\Margin\BulkPricePreview;
use Thelia\Domain\Purchasing\Margin\PriceTarget;

/**
 * The bulk pricing from the cost the product list offers, on the services of the core. They are
 * built here, when a screen needs them, so the theme still boots on a core that does not have
 * them: MarginScreens::mayPriceFromCost() says whether it does.
 */
final readonly class PriceFromCostScreen
{
    public function __construct(
        private EventDispatcherInterface $dispatcher,
        private BundleCore $bundles,
    ) {
    }

    /**
     * @param list<int> $productIds
     *
     * @throws InvalidPriceTargetException when the mode or the value cannot give a price
     */
    public function preview(array $productIds, string $mode, string $value): BulkPricePreview
    {
        $priceMode = PriceMode::tryFrom($mode) ?? throw new InvalidPriceTargetException('Choose a coefficient or a markup rate.');

        return $this->bulk()->preview($productIds, new PriceTarget($priceMode, trim($value)));
    }

    /**
     * @return int the number of prices written
     */
    public function apply(BulkPricePreview $preview): int
    {
        return $this->bulk()->apply($preview);
    }

    private function bulk(): BulkPriceFromCost
    {
        // A bundle is priced from the cost of its composition, on a core that has bundles.
        return new BulkPriceFromCost(
            new ReferenceCostProvider(new CurrencyConverter()),
            $this->dispatcher,
            $this->bundles->isAvailable() ? $this->bundles->resolver() : null,
        );
    }
}
