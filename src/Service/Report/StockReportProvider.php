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

namespace BackOfficeDefaultTwigBundle\Service\Report;

use BackOfficeDefaultTwigBundle\DTO\Dashboard\DateRange;
use BackOfficeDefaultTwigBundle\DTO\Report\StockReport;
use BackOfficeDefaultTwigBundle\Service\Dashboard\PeriodOptions;
use Propel\Runtime\Propel;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Thelia\Model\Currency;
use Thelia\Model\OrderStatus;
use Thelia\Model\ProductSaleElements;

/**
 * The "Reports > Stock" screen: what the stock is worth, how fast it sells and what does not sell.
 * Read straight from the tables, a combination per row, virtual products left out.
 *
 * The sales are the orders the shop has been paid for (paid, processing, sent), by the reference of
 * the combination the order line kept.
 */
final readonly class StockReportProvider
{
    public const ROUTE_VALUATION = 'admin.reports.stock.valuation';

    public const ROUTE_ROTATION = 'admin.reports.stock.rotation';

    public const ROUTE_DORMANT = 'admin.reports.stock.dormant';

    public const TAB_VALUATION = 'valuation';

    public const TAB_ROTATION = 'rotation';

    public const TAB_DORMANT = 'dormant';

    /** Purchase price when it is entered, else selling price excl. tax. */
    public const METHOD_COST = 'cost';

    /** Selling price excl. tax, whatever the purchase price. */
    public const METHOD_SELLING = 'selling';

    public const PER_PAGE = 25;

    public const DORMANT_DAYS_DEFAULT = 180;

    public const DORMANT_DAYS_MAX = 3650;

    private const ROUTES = [
        self::TAB_VALUATION => self::ROUTE_VALUATION,
        self::TAB_ROTATION => self::ROUTE_ROTATION,
        self::TAB_DORMANT => self::ROUTE_DORMANT,
    ];

    private const EXPORT_REFS = [
        self::TAB_VALUATION => 'thelia.export.stock_valuation',
        self::TAB_ROTATION => 'thelia.export.stock_rotation',
        self::TAB_DORMANT => 'thelia.export.dormant_stock',
    ];

    private const SALE_STATUS_CODES = [OrderStatus::CODE_PAID, OrderStatus::CODE_PROCESSING, OrderStatus::CODE_SENT];

    public function __construct(
        private PeriodOptions $periodOptions,
        private ReportScreen $screen,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public static function routeOf(string $tab): string
    {
        return self::ROUTES[$tab];
    }

    public function compute(string $tab, DateRange $range, int $page, string $locale, ?string $direction = null, ?string $method = null, int $dormantDays = self::DORMANT_DAYS_DEFAULT): StockReport
    {
        $currencyId = (int) Currency::getDefaultCurrency()->getId();
        $page = max(1, $page);
        // The slowest references first, unless the reverse is asked for: the rotation tab is where a shop looks for what sleeps.
        $descending = 'desc' === $direction;
        $method = self::METHOD_SELLING === $method ? self::METHOD_SELLING : self::METHOD_COST;
        // The method is a parameter of the URL only when it is not the default; the rotation has no value to price.
        $methodParameters = self::METHOD_SELLING === $method && self::TAB_ROTATION !== $tab ? ['method' => $method] : [];
        $dormantDays = $dormantDays >= 1 && $dormantDays <= self::DORMANT_DAYS_MAX ? $dormantDays : self::DORMANT_DAYS_DEFAULT;
        $kept = (self::TAB_ROTATION === $tab ? ['dir' => $descending ? 'desc' : 'asc'] : []) + $methodParameters
            + (self::TAB_DORMANT === $tab && self::DORMANT_DAYS_DEFAULT !== $dormantDays ? ['days' => $dormantDays] : []);
        $offset = ($page - 1) * self::PER_PAGE;
        $total = null;

        if (self::TAB_VALUATION === $tab) {
            ['count' => $count, 'value' => $total] = $this->valuationTotals($currencyId, $locale, $method);
            $rows = $this->valuationRows($currencyId, $locale, $offset, $method);
        } elseif (self::TAB_ROTATION === $tab) {
            $count = $this->scalar('SELECT COUNT(*) FROM ('.$this->rotationSql().') AS sub', $this->salesParameters($range, $locale));
            $rows = $this->page($this->rotationSql().' ORDER BY rotation '.($descending ? 'DESC' : 'ASC').', sold DESC, ref', $this->salesParameters($range, $locale), $offset);
        } else {
            $now = new \DateTimeImmutable();
            $dormantRange = new DateRange($now->modify('-'.$dormantDays.' days'), $now, DateRange::PRESET_CUSTOM);
            $count = $this->scalar('SELECT COUNT(*) FROM ('.$this->dormantSql($currencyId, $method).') AS sub', $this->salesParameters($dormantRange, $locale));
            $rows = $this->page($this->dormantSql($currencyId, $method).' ORDER BY quantity DESC, ref', $this->salesParameters($dormantRange, $locale), $offset);
        }

        return new StockReport(
            tab: $tab,
            range: $range,
            tabs: $this->tabs($tab, $range, $methodParameters),
            method: $method,
            methodOptions: self::TAB_ROTATION === $tab ? [] : $this->methodOptions($tab, $range, $method),
            periodOptions: self::TAB_ROTATION !== $tab ? [] : $this->periodOptions->build($range, self::ROUTES[$tab], $kept),
            formUrl: $this->urls->generate(self::ROUTES[$tab]),
            rows: $rows,
            pagination: [
                'route' => self::ROUTES[$tab],
                'params' => ReportScreen::periodParameters($range) + $kept,
                'current' => $page,
                'last' => max(1, (int) ceil($count / self::PER_PAGE)),
                'total' => $count,
            ],
            totalValue: $total,
            currencyCode: (string) Currency::getDefaultCurrency()->getCode(),
            direction: $descending ? 'desc' : 'asc',
            sortUrl: self::TAB_ROTATION === $tab ? $this->urls->generate(self::ROUTES[$tab], ReportScreen::periodParameters($range) + ['dir' => $descending ? 'asc' : 'desc']) : null,
            export: $this->screen->export(self::EXPORT_REFS[$tab], $range->from, $range->to, $locale),
        );
    }

    /**
     * The cost of a unit when it is entered, else its selling price excl. tax (the promotion when
     * it is on): the account of a shop is not made from selling prices, the screen says so.
     */
    private static function unitValueSql(string $method): string
    {
        $price = 'IF(pse.promo = 1 AND pp.promo_price IS NOT NULL, pp.promo_price, pp.price)';

        return self::usesPurchasePrice($method) ? 'COALESCE(pse.purchase_price, '.$price.')' : $price;
    }

    private static function usesPurchasePrice(string $method): bool
    {
        return self::METHOD_COST === $method && self::hasPurchasePrice();
    }

    /** Always true on a core from 3.5.0: the theme still runs on one without the column. */
    private static function hasPurchasePrice(): bool
    {
        return method_exists(ProductSaleElements::class, 'getPurchasePrice'); // @phpstan-ignore function.alreadyNarrowedType
    }

    private function valuationFrom(): string
    {
        return ' FROM product_sale_elements pse
            JOIN product p ON p.id = pse.product_id
            LEFT JOIN product_i18n pi ON pi.id = p.id AND pi.locale = :locale
            LEFT JOIN product_price pp ON pp.product_sale_elements_id = pse.id AND pp.currency_id = :currency
            WHERE p.virtual = 0 AND pse.quantity > 0';
    }

    /**
     * @return array{count: int, value: float}
     */
    private function valuationTotals(int $currencyId, string $locale, string $method): array
    {
        $statement = Propel::getConnection()->prepare('SELECT COUNT(*) AS count, COALESCE(SUM(pse.quantity * COALESCE('.self::unitValueSql($method).', 0)), 0) AS value'.$this->valuationFrom());
        $statement->execute([':currency' => $currencyId, ':locale' => $locale]);
        $row = $statement->fetch(\PDO::FETCH_ASSOC);

        return ['count' => (int) $row['count'], 'value' => (float) $row['value']];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function valuationRows(int $currencyId, string $locale, int $offset, string $method): array
    {
        $purchase = self::usesPurchasePrice($method) ? 'pse.purchase_price IS NOT NULL' : '0';
        $sql = 'SELECT pse.ref, p.id AS product_id, pi.title, pse.quantity, '.self::unitValueSql($method).' AS unit_value,
                '.$purchase.' AS from_cost, pse.quantity * COALESCE('.self::unitValueSql($method).', 0) AS value'
            .$this->valuationFrom().' ORDER BY value DESC, pse.ref';

        return $this->page($sql, [':currency' => $currencyId, ':locale' => $locale], $offset);
    }

    /**
     * The sales of every combination in the period, by the reference its order lines kept.
     */
    private function salesJoin(): string
    {
        return 'JOIN `order` o ON o.id = op.order_id AND o.created_at BETWEEN :from AND :to
            JOIN order_status os ON os.id = o.status_id AND os.code IN ('.$this->statusPlaceholders().')';
    }

    private function statusPlaceholders(): string
    {
        return implode(', ', array_map(static fn (int $index): string => ':status'.$index, array_keys(self::SALE_STATUS_CODES)));
    }

    /**
     * @return array<string, mixed>
     */
    private function salesParameters(DateRange $range, string $locale): array
    {
        $parameters = [':from' => $range->fromSql(), ':to' => $range->toSql(), ':locale' => $locale];
        foreach (self::SALE_STATUS_CODES as $index => $code) {
            $parameters[':status'.$index] = $code;
        }

        return $parameters;
    }

    /**
     * Rotation = sold / average stock, the average stock being estimated as the stock now plus
     * half of what sold since: the screen says it is an estimate. A combination without sale in
     * the period turns over zero times and is listed, unless it has no stock either.
     */
    private function rotationSql(): string
    {
        // The sales are read per combination, by the index of the order line reference: a join to
        // a grouped subquery has no key and took 108 s over 100,000 combinations and as many lines.
        return 'SELECT t.ref, t.product_id, pi.title, t.quantity, COALESCE(t.sold, 0) AS sold,
                COALESCE(t.sold, 0) / NULLIF(t.quantity + COALESCE(t.sold, 0) / 2, 0) AS rotation
            FROM (
                SELECT pse.ref, pse.product_id, pse.quantity, (
                    SELECT SUM(op.quantity) FROM order_product op '.$this->salesJoin().'
                    WHERE op.product_sale_elements_ref = pse.ref
                ) AS sold
                FROM product_sale_elements pse
                JOIN product p ON p.id = pse.product_id
                WHERE p.virtual = 0
            ) t
            LEFT JOIN product_i18n pi ON pi.id = t.product_id AND pi.locale = :locale
            WHERE t.sold IS NOT NULL OR t.quantity > 0';
    }

    private function dormantSql(int $currencyId, string $method): string
    {
        $purchase = self::usesPurchasePrice($method) ? 'pse.purchase_price IS NOT NULL' : '0';

        return 'SELECT pse.ref, p.id AS product_id, pi.title, pse.quantity, '.self::unitValueSql($method).' AS unit_value,
                '.$purchase.' AS from_cost, pse.quantity * COALESCE('.self::unitValueSql($method).', 0) AS value
            FROM product_sale_elements pse
            JOIN product p ON p.id = pse.product_id
            LEFT JOIN product_i18n pi ON pi.id = p.id AND pi.locale = :locale
            LEFT JOIN product_price pp ON pp.product_sale_elements_id = pse.id AND pp.currency_id = '.$currencyId.'
            WHERE p.virtual = 0 AND NOT EXISTS (
                SELECT 1 FROM order_product op '.$this->salesJoin().'
                WHERE op.product_sale_elements_ref = pse.ref
            )';
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function scalar(string $sql, array $parameters): int
    {
        $statement = Propel::getConnection()->prepare($sql);
        $statement->execute($parameters);

        return (int) $statement->fetchColumn();
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return list<array<string, mixed>>
     */
    private function page(string $sql, array $parameters, int $offset): array
    {
        $statement = Propel::getConnection()->prepare($sql.' LIMIT :limit OFFSET :offset');
        foreach ($parameters as $name => $value) {
            $statement->bindValue($name, $value, \is_int($value) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        }
        $statement->bindValue(':limit', self::PER_PAGE, \PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, \PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * The two ways to value the stock, on the valuation and the dormant stock tabs.
     *
     * @return list<array{value: string, label: string, active: bool, url: string}>
     */
    private function methodOptions(string $tab, DateRange $range, string $method): array
    {
        $labels = [
            self::METHOD_COST => $this->translator->trans('Purchase price, else selling price'),
            self::METHOD_SELLING => $this->translator->trans('Selling price excl. tax'),
        ];
        $parameters = self::TAB_VALUATION === $tab ? [] : ReportScreen::periodParameters($range);

        $options = [];
        foreach ($labels as $value => $label) {
            $options[] = [
                'value' => $value,
                'label' => $label,
                'active' => $value === $method,
                'url' => $this->urls->generate(self::ROUTES[$tab], self::METHOD_SELLING === $value ? $parameters + ['method' => $value] : $parameters),
            ];
        }

        return $options;
    }

    /**
     * @param array<string, string> $methodParameters
     *
     * @return list<array{key: string, label: string, url: string, active: bool}>
     */
    private function tabs(string $current, DateRange $range, array $methodParameters): array
    {
        $labels = [
            self::TAB_VALUATION => $this->translator->trans('Stock value'),
            self::TAB_ROTATION => $this->translator->trans('Stock rotation'),
            self::TAB_DORMANT => $this->translator->trans('Dormant stock'),
        ];

        $tabs = [];
        foreach ($labels as $key => $label) {
            $tabs[] = [
                'key' => $key,
                'label' => $label,
                'url' => $this->urls->generate(self::ROUTES[$key], self::TAB_VALUATION === $key ? $methodParameters : (self::TAB_DORMANT === $key ? $methodParameters : []) + ReportScreen::periodParameters($range)),
                'active' => $key === $current,
            ];
        }

        return $tabs;
    }
}
