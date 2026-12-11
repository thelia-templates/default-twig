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

use BackOfficeDefaultTwigBundle\DTO\Dashboard\DateRange;
use BackOfficeDefaultTwigBundle\Service\Admin\AdminAccessChecker;
use BackOfficeDefaultTwigBundle\Service\Bundle\BundleCore;
use BackOfficeDefaultTwigBundle\Service\Dashboard\PeriodOptions;
use BackOfficeDefaultTwigBundle\Service\Report\ReportScreen;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Thelia\Domain\Catalog\Bundle\Exception\InvalidBundleCompositionException;
use Thelia\Domain\Pricing\CurrencyConverter;
use Thelia\Domain\Purchasing\Cost\ReferenceCostProvider;
use Thelia\Domain\Purchasing\Enum\MarginGrouping;
use Thelia\Domain\Purchasing\Margin\Margin;
use Thelia\Domain\Purchasing\Margin\MarginCalculator;
use Thelia\Domain\Purchasing\Margin\OrderMargin;
use Thelia\Domain\SaleUnit\Access\AdminSaleUnitScope;
use Thelia\Model\Currency;
use Thelia\Model\OrderStatusQuery;

/**
 * What the back office shows of the margins: the report of a period, the margin of an order,
 * and the cost of the combinations a product sheet computes its live margins from. All of it
 * only for the administrators who hold the right on the purchase prices and margins, and only
 * on a core that computes margins: null otherwise, and the screen shows nothing.
 */
final readonly class MarginScreens
{
    /** AdminResources::PURCHASE_PRICE, spelled out so the theme still boots on a core without it. */
    public const RESOURCE = 'admin.purchase-price';

    public const ROUTE = 'admin.reports.margin';

    private const EXPORT_REFS = [
        'product' => 'thelia.export.margin_by_product',
        'category' => 'thelia.export.margin_by_category',
        'supplier' => 'thelia.export.margin_by_supplier',
    ];

    public function __construct(
        private AdminAccessChecker $access,
        private AdminSaleUnitScope $saleUnitScope,
        private PeriodOptions $periodOptions,
        private ReportScreen $screen,
        private UrlGeneratorInterface $urls,
        private BundleCore $bundles,
    ) {
    }

    public static function coreComputesMargins(): bool
    {
        return class_exists(MarginCalculator::class);
    }

    public function mayView(): bool
    {
        return self::coreComputesMargins() && $this->access->canView(self::RESOURCE);
    }

    public static function grouping(?string $requested): string
    {
        return \array_key_exists((string) $requested, self::EXPORT_REFS) ? (string) $requested : 'category';
    }

    /**
     * @return array<string, mixed>
     */
    public function report(DateRange $range, string $grouping, string $locale): array
    {
        $by = MarginGrouping::from($grouping);
        $rows = (new MarginCalculator())->report($range->from, $range->to, $by, $this->saleUnitScope->allowedSaleUnitIds(), $locale);
        $kept = ['by' => $grouping];

        return [
            'rows' => $rows,
            'total' => MarginCalculator::totalOf($rows, $by),
            'grouping' => $grouping,
            'range' => $range,
            'currency' => (string) Currency::getDefaultCurrency()->getCode(),
            'periodOptions' => $this->periodOptions->build($range, self::ROUTE, $kept),
            'groupings' => array_map(fn (string $value): array => [
                'value' => $value,
                'active' => $value === $grouping,
                'url' => $this->urls->generate(self::ROUTE, ReportScreen::periodParameters($range) + ['by' => $value]),
            ], array_keys(self::EXPORT_REFS)),
            'formUrl' => $this->urls->generate(self::ROUTE),
            'formFields' => $kept,
            'export' => $this->screen->export(self::EXPORT_REFS[$grouping], $range->from, $range->to, $locale),
        ];
    }

    /**
     * The margin of an order, null for an administrator without the right or on an older core.
     */
    public function ofOrder(int $orderId): ?OrderMargin
    {
        return $this->mayView() ? (new MarginCalculator())->forOrder($orderId) : null;
    }

    /**
     * Whether the margin of an order is only indicative: the report counts the paid orders
     * (paid, processing, sent) and an order refunded was paid, so the others are not paid yet.
     */
    public function isIndicative(int $statusId): bool
    {
        return !\in_array($statusId, OrderStatusQuery::getPaidStatusIdList(), true)
            && !\in_array($statusId, OrderStatusQuery::getRefundedStatusIdList(), true);
    }

    /**
     * The cost of each combination of the grid and the margin of its price and of its sale price,
     * by sale element id, for the combinations that have a cost. The prices are excluding taxes,
     * in the default currency: null for another currency, whose prices are not the ones the
     * cost is in, and for an administrator without the right. A bundle has no cost of its own:
     * its combinations show the sum of the costs of its default composition, as an order of it
     * would freeze it.
     *
     * @param list<array{id: int, price: float|string|null, sale_price: float|string|null}> $rows
     *
     * @return array<int, array{cost: string, price: Margin|null, salePrice: Margin|null}>|null
     */
    public function ofCombinations(array $rows, bool $defaultCurrency, ?int $bundleProductId = null): ?array
    {
        if (!$defaultCurrency) {
            return null;
        }

        $costs = null === $bundleProductId
            ? $this->costsOf(array_map(static fn (array $row): int => (int) $row['id'], $rows))
            : $this->bundleCostsOf($bundleProductId, array_map(static fn (array $row): int => (int) $row['id'], $rows));

        if (null === $costs) {
            return null;
        }

        $margins = [];

        foreach ($rows as $row) {
            $cost = $costs[(int) $row['id']] ?? null;

            if (null === $cost) {
                continue;
            }

            $margins[(int) $row['id']] = [
                'cost' => $cost,
                'price' => self::ofPrice($row['price'], $cost),
                'salePrice' => self::ofPrice($row['sale_price'], $cost),
            ];
        }

        return $margins;
    }

    private static function ofPrice(float|string|null $price, string $cost): ?Margin
    {
        return null === $price || '' === $price ? null : MarginCalculator::ofPrice(number_format((float) $price, 6, '.', ''), $cost);
    }

    /**
     * The cost of a bundle, the same for each of its combinations: the sum of the costs of the
     * components of its default composition, null as soon as one of them has none.
     *
     * @param list<int> $saleElementsIds
     *
     * @return array<int, string|null>|null
     */
    private function bundleCostsOf(int $bundleProductId, array $saleElementsIds): ?array
    {
        if (!$this->mayView()) {
            return null;
        }

        $cost = null;

        if ($this->bundles->isAvailable()) {
            try {
                $composition = $this->bundles->resolver()->resolve($bundleProductId);
            } catch (InvalidBundleCompositionException) {
                $composition = null;
            }

            $quantities = [];

            foreach ($this->bundles->items()->forBundles([$bundleProductId])[$bundleProductId] ?? [] as $item) {
                $quantity = (float) ($composition?->quantityOf((int) $item->getId()) ?? 0);

                if ($quantity > 0 && null !== $item->getProductSaleElementsId()) {
                    $id = (int) $item->getProductSaleElementsId();
                    $quantities[$id] = ($quantities[$id] ?? 0.0) + $quantity;
                }
            }

            $cost = (new ReferenceCostProvider(new CurrencyConverter()))->forComposition($quantities);
        }

        return array_fill_keys($saleElementsIds, $cost);
    }

    /**
     * The reference cost of each combination, by sale element id, for the margins the product
     * sheet computes as the price is typed; null for an administrator without the right.
     *
     * @param list<int> $saleElementsIds
     *
     * @return array<int, string|null>|null
     */
    public function costsOf(array $saleElementsIds): ?array
    {
        if (!$this->mayView()) {
            return null;
        }

        return (new ReferenceCostProvider(new CurrencyConverter()))->forSaleElements($saleElementsIds);
    }
}
