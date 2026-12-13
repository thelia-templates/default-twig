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

namespace BackOfficeDefaultTwigBundle\Tests\Http;

use BackOfficeDefaultTwigBundle\Tests\Support\DrivesStockReportScreen;
use Thelia\Core\Security\AccessManager;
use Thelia\Model\Currency;
use Thelia\Model\ProductSaleElements;
use Thelia\Model\ProductSaleElementsSupplier;
use Thelia\Model\Supplier;
use Thelia\Test\WebIntegrationTestCase;

/**
 * The valuation tab of "Reports > Stock": which combinations are listed, at which price, by which method.
 */
final class StockValuationReportTest extends WebIntegrationTestCase
{
    use DrivesStockReportScreen;

    private const VALUATION_URL = '/admin/reports/stock/valuation';

    private const PER_PAGE = 25;

    public function testOnlyTheCombinationsInStockAreListedWhateverTheEmptyOnesHold(): void
    {
        $this->product('VAL-IN', 70.0, 3);
        $this->product('VAL-ZERO', 70.0, 0);
        $this->product('VAL-NEGATIVE', 70.0, -2);
        $this->product('VAL-VIRTUAL', 70.0, 5)->setVirtual(1)->save($this->getPropelConnection());

        // Every page: the query leaves the empty and negative stocks out, so no page may show them.
        $refs = implode(' | ', array_column($this->listing(self::VALUATION_URL), 'text'));
        self::assertStringContainsString('VAL-IN', $refs);
        self::assertStringNotContainsString('VAL-ZERO', $refs);
        self::assertStringNotContainsString('VAL-NEGATIVE', $refs);
        self::assertStringNotContainsString('VAL-VIRTUAL', $refs);
    }

    public function testABundleIsNotListedNorCountedInTheTotal(): void
    {
        $before = $this->valuationTotal();
        $this->product('VAL-BUNDLE', 10.0, 5)->setIsBundle(1)->save($this->getPropelConnection());

        self::assertEqualsWithDelta($before, $this->valuationTotal(), 0.001, 'the stock of a bundle is the one of its components');
        self::assertStringNotContainsString('VAL-BUNDLE', implode(' | ', array_column($this->listing(self::VALUATION_URL), 'text')));
    }

    public function testAnEmptyOrNegativeStockAndAVirtualProductAddNothingToTheTotal(): void
    {
        $before = $this->valuationTotal();
        $this->product('TOT-IN', 70.0, 3);
        $this->product('TOT-NEGATIVE', 70.0, -2);
        $this->product('TOT-ZERO', 70.0, 0);
        $this->product('TOT-VIRTUAL', 70.0, 5)->setVirtual(1)->save($this->getPropelConnection());

        // Only 3 * 70: a negative stock does not take anything off the total.
        self::assertEqualsWithDelta($before + 210, $this->valuationTotal(), 0.01);
    }

    public function testWithoutTheRightOnThePurchasePricesTheStockIsValuedAtTheSellingPriceOnly(): void
    {
        $this->pse($this->product('PRICE-HIDDEN', 90.0, 4))->setPurchasePrice('60')->save($this->getPropelConnection());
        $catalogOnly = $this->factory->restrictedAdmin(['admin.product' => [AccessManager::VIEW]]);
        $catalogOnly->eraseCredentials();
        $this->injector?->setAdmin($catalogOnly);

        $row = $this->rowOfListing('PRICE-HIDDEN', self::VALUATION_URL);

        self::assertEqualsWithDelta(90.0, $row['unit'], 0.01, 'the purchase price is not used');
        self::assertEqualsWithDelta(360.0, $row['value'], 0.01);
        self::assertStringNotContainsString('Cost', $row['text']);
        self::assertCount(0, $this->client->getCrawler()->filter('[data-testid="report-method-options"]'), 'no method to choose');
        self::assertCount(0, $this->client->getCrawler()->filter('[data-testid="report-stock-mixed-note"]'));

        $this->client->request('GET', self::VALUATION_URL.'?method=cost');
        self::assertCount(0, $this->client->getCrawler()->filter('[data-testid="report-method-options"]'), 'the URL does not open the cost either');
    }

    public function testTheTotalIsAlsoAtTheFootOfTheTable(): void
    {
        $this->product('TOTAL-FOOT', 10.0, 3);

        $this->client->request('GET', self::VALUATION_URL);
        $crawler = $this->client->getCrawler();

        $footer = $crawler->filter('[data-testid="report-stock-table"] tfoot [data-testid="report-stock-total-footer"]');
        self::assertCount(1, $footer);
        self::assertSame($crawler->filter('[data-testid="report-stock-total"]')->text(), $footer->text());
    }

    public function testWithoutPurchasePriceTheMainSupplierGivesTheCost(): void
    {
        $pse = $this->pse($this->product('PRICE-SUPPLIED', 90.0, 2));
        $supplier = (new Supplier())->setName('Supplier of PRICE-SUPPLIED')->setCurrencyId(Currency::getDefaultCurrency()->getId());
        $supplier->save($this->getPropelConnection());
        (new ProductSaleElementsSupplier())->setSupplierId($supplier->getId())->setProductSaleElementsId($pse->getId())->setPrice('35')->setIsMain(1)->save($this->getPropelConnection());

        $row = $this->rowOfListing('PRICE-SUPPLIED', self::VALUATION_URL);

        self::assertEqualsWithDelta(35.0, $row['unit'], 0.01);
        self::assertStringContainsString('Cost', $row['text']);
        self::assertEqualsWithDelta(70.0, $row['value'], 0.01);
    }

    public function testTheUnitPriceIsThePurchasePriceWhenEnteredElseTheSellingPriceAndTheRowSaysWhich(): void
    {
        if (!method_exists(ProductSaleElements::class, 'setPurchasePrice')) {
            self::markTestSkipped('The core has no purchase price: every row is at its selling price.');
        }

        $this->pse($this->product('PRICE-COST', 90.0, 4))->setPurchasePrice('60')->save($this->getPropelConnection());
        $this->product('PRICE-SELL', 90.0, 2);

        $costed = $this->rowOfListing('PRICE-COST', self::VALUATION_URL);
        self::assertEqualsWithDelta(60.0, $costed['unit'], 0.01);
        self::assertStringContainsString('Cost', $costed['text']);
        self::assertEqualsWithDelta(240.0, $costed['value'], 0.01);
        $priced = $this->rowOfListing('PRICE-SELL', self::VALUATION_URL);
        self::assertEqualsWithDelta(90.0, $priced['unit'], 0.01);
        self::assertStringContainsString('Selling price excl. tax', $priced['text']);
        self::assertEqualsWithDelta(180.0, $priced['value'], 0.01);
    }

    public function testTheMethodAppliedIsShownAndTheSellingMethodIgnoresThePurchasePrice(): void
    {
        if (!method_exists(ProductSaleElements::class, 'setPurchasePrice')) {
            self::markTestSkipped('The core has no purchase price: both methods give the same figure.');
        }

        $this->pse($this->product('METHOD-ROW', 90.0, 4))->setPurchasePrice('60')->save($this->getPropelConnection());

        $this->assertPageRenders(self::VALUATION_URL);
        self::assertSame('cost', $this->methodOfTheActiveOption());
        self::assertStringContainsString('Cost, else selling price', $this->client->getCrawler()->filter('[data-testid="report-method-cost"]')->text());

        $this->assertPageRenders(self::VALUATION_URL.'?method=selling');
        self::assertSame('selling', $this->methodOfTheActiveOption());
        $row = $this->rowOfListing('METHOD-ROW', self::VALUATION_URL.'?method=selling');
        self::assertEqualsWithDelta(90.0, $row['unit'], 0.01);
        self::assertStringContainsString('Selling price excl. tax', $row['text']);
        self::assertStringNotContainsString('Cost', $row['text']);
    }

    public function testWithNoPurchasePriceEveryRowIsAtItsSellingPriceExclTaxAndTheScreenSaysItIsNotAnAccountingValue(): void
    {
        $this->product('NOCOST-A', 90.0, 4);
        $this->product('NOCOST-B', 12.5, 2);

        $a = $this->rowOfListing('NOCOST-A', self::VALUATION_URL);
        self::assertEqualsWithDelta(90.0, $a['unit'], 0.01);
        self::assertEqualsWithDelta(360.0, $a['value'], 0.01);
        self::assertStringContainsString('Selling price excl. tax', $a['text']);
        self::assertStringNotContainsString('Cost', $a['text']);
        $b = $this->rowOfListing('NOCOST-B', self::VALUATION_URL);
        self::assertEqualsWithDelta(12.5, $b['unit'], 0.01);
        self::assertEqualsWithDelta(25.0, $b['value'], 0.01);

        $this->assertPageRenders(self::VALUATION_URL);
        self::assertStringContainsString('not an accounting value', $this->client->getCrawler()->filter('[data-testid="report-stock-warning"]')->text());
        self::assertStringContainsString('history of purchase prices is not kept', $this->client->getCrawler()->filter('[data-testid="report-stock-history-note"]')->text());
    }

    public function testWithPurchasePricesOnSomeCombinationsOnlyTheTotalIsMixedAndTheScreenSaysItIsNotAnAccountingValue(): void
    {
        if (!method_exists(ProductSaleElements::class, 'setPurchasePrice')) {
            self::markTestSkipped('The core has no purchase price: there is no mixed valuation.');
        }

        $before = $this->valuationTotal();
        $this->pse($this->product('MIXED-COST', 90.0, 4))->setPurchasePrice('60')->save($this->getPropelConnection());
        $this->product('MIXED-SELL', 90.0, 2);

        // 4 * 60 (purchase price) + 2 * 90 (selling price): two bases in one total.
        self::assertEqualsWithDelta($before + 420, $this->valuationTotal(), 0.01);
        $warning = $this->client->getCrawler()->filter('[data-testid="report-stock-warning"]')->text('', true);
        self::assertStringContainsString('its cost when it is known (its purchase price, else the price of its main supplier), else at its selling price excl. tax', $warning);
        self::assertStringContainsString('not an accounting value', $warning);
        self::assertStringContainsString('mixed', $this->client->getCrawler()->filter('[data-testid="report-stock-mixed-note"]')->text('', true));
        self::assertStringContainsString('Cost', $this->rowOfListing('MIXED-COST', self::VALUATION_URL)['text']);
        self::assertStringContainsString('Selling price excl. tax', $this->rowOfListing('MIXED-SELL', self::VALUATION_URL)['text']);
    }

    public function testTheTotalShownIsTheSumOfTheValuesOfTheRowsOfEveryPage(): void
    {
        $this->product('SUM-A', 70.0, 3);
        $this->product('SUM-B', 12.5, 2);

        $sum = array_sum(array_column($this->listing(self::VALUATION_URL), 'value'));

        self::assertEqualsWithDelta($sum, $this->valuationTotal(), 0.01);
    }

    public function testThePagesHoldTwentyFiveRowsAndTheTotalCoversEveryPageAndNotThePageShown(): void
    {
        $before = $this->valuationTotal();
        for ($index = 0; $index < self::PER_PAGE + 2; ++$index) {
            $this->product('PAGE'.$index, 10.0, 1);
        }
        $expected = $before + 10 * (self::PER_PAGE + 2);

        $this->assertPageRenders(self::VALUATION_URL);
        self::assertCount(self::PER_PAGE, $this->client->getCrawler()->filter('[data-testid="report-stock-row"]'));
        $firstPage = array_sum($this->client->getCrawler()->filter('[data-testid="report-stock-value"]')->each(fn ($cell): float => $this->amount($cell->text('', true))));
        $firstRefs = $this->client->getCrawler()->filter('[data-testid="report-stock-row"] code')->each(static fn ($code): string => $code->text('', true));

        // The total is the same on every page, and the rows of one page fall short of it.
        self::assertEqualsWithDelta($expected, $this->valuationTotal(), 0.01);
        self::assertLessThan($expected, $firstPage);
        self::assertEqualsWithDelta($expected, $this->valuationTotal(self::VALUATION_URL.'?page=2'), 0.01);

        // The second page (OFFSET 25) holds the rest: at least our two last rows, none of the first page.
        $secondRefs = $this->client->getCrawler()->filter('[data-testid="report-stock-row"] code')->each(static fn ($code): string => $code->text('', true));
        self::assertGreaterThanOrEqual(2, \count($secondRefs));
        self::assertLessThanOrEqual(self::PER_PAGE, \count($secondRefs));
        self::assertSame([], array_intersect($firstRefs, $secondRefs));
    }

    /**
     * Every row of every page of the list, the amounts read as numbers whatever the separators of the locale.
     *
     * @return list<array{ref: string, text: string, unit: float, value: float}>
     */
    private function listing(string $url): array
    {
        $rows = [];
        for ($page = 1; $page <= 400; ++$page) {
            $this->assertPageRenders($url.(str_contains($url, '?') ? '&' : '?').'page='.$page);
            $found = $this->client->getCrawler()->filter('[data-testid="report-stock-row"]')->each(fn ($row): array => [
                'ref' => $row->filter('td')->eq(0)->text('', true),
                'text' => $row->text('', true),
                'unit' => $this->amount($row->filter('td')->eq(3)->text('', true)),
                'value' => $this->amount($row->filter('[data-testid="report-stock-value"]')->text('', true)),
            ]);
            $rows = [...$rows, ...$found];
            if (\count($found) < self::PER_PAGE) {
                break;
            }
            if (400 === $page) {
                self::fail('The listing is still full on page 400: the walk would stop short of the rest.');
            }
        }

        return $rows;
    }

    /**
     * @return array{ref: string, text: string, unit: float, value: float}
     */
    private function rowOfListing(string $ref, string $url): array
    {
        foreach ($this->listing($url) as $row) {
            if ($ref === $row['ref']) {
                return $row;
            }
        }

        self::fail($ref.' is not listed.');
    }
}
