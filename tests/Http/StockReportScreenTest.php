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

use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Model\Admin;
use Thelia\Model\ConfigQuery;
use Thelia\Model\Currency;
use Thelia\Model\ExportQuery;
use Thelia\Model\OrderStatus;
use Thelia\Model\Product;
use Thelia\Model\ProductSaleElements;
use Thelia\Model\ProductSaleElementsQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The "Reports > Stock" screen: what the stock is worth, how fast it sells, what does not sell.
 */
final class StockReportScreenTest extends WebIntegrationTestCase
{
    private const VALUATION_URL = '/admin/reports/stock/valuation';

    private const ROTATION_URL = '/admin/reports/stock/rotation';

    private const DORMANT_URL = '/admin/reports/stock/dormant';

    private ?AdminSessionInjector $injector = null;

    private FixtureFactory $factory;

    protected function setUp(): void
    {
        parent::setUp();

        if (ConfigQuery::read('active-admin-template') !== 'default-twig') {
            self::markTestSkipped('The Twig back-office is not the active admin template of the test shop: its routes are not registered.');
        }

        $this->injector = new AdminSessionInjector();
        $this->getService(EventDispatcherInterface::class)->addSubscriber($this->injector);
        $this->factory = new FixtureFactory($this->getPropelConnection());
        $admin = $this->factory->admin();
        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);
    }

    protected function tearDown(): void
    {
        $this->injector?->clear();

        parent::tearDown();
    }

    public function testTheValuationUsesThePurchasePriceThenTheSellingPriceAndLeavesOutVirtualAndEmptyStock(): void
    {
        $before = $this->valuationTotal();
        $costed = $this->product('COSTED', 1000.0, 4);
        if (method_exists(ProductSaleElements::class, 'setPurchasePrice')) {
            $this->pse($costed)->setPurchasePrice('600')->save($this->getPropelConnection());
        }
        $this->product('PRICED', 1000.0, 3);
        $this->product('EMPTY', 1000.0, 0);
        $virtual = $this->product('VIRTUAL', 1000.0, 5);
        $virtual->setVirtual(1)->save($this->getPropelConnection());

        $this->assertPageRenders(self::VALUATION_URL);

        $costedUnit = method_exists(ProductSaleElements::class, 'setPurchasePrice') ? 600 : 1000;
        self::assertEqualsWithDelta($before + 4 * $costedUnit + 3 * 1000, $this->valuationTotal(), 0.01);
        self::assertStringContainsString('not an accounting value', $this->client->getCrawler()->filter('[data-testid="report-stock-warning"]')->text());
        $rows = $this->rowsText();
        self::assertStringContainsString('COSTED', $rows);
        self::assertStringContainsString('PRICED', $rows);
        self::assertStringNotContainsString('EMPTY', $rows);
        self::assertStringNotContainsString('VIRTUAL', $rows);
    }

    public function testTheSellingPriceMethodValuesEveryCombinationAtItsSellingPriceWhateverItsPurchasePrice(): void
    {
        if (!method_exists(ProductSaleElements::class, 'setPurchasePrice')) {
            self::markTestSkipped('The core has no purchase price: both methods give the same figure.');
        }

        $this->pse($this->product('METHODCOSTED', 1000.0, 4))->setPurchasePrice('600')->save($this->getPropelConnection());
        $this->pse($this->product('METHODB', 10.0, 1))->setPurchasePrice('3')->save($this->getPropelConnection());

        $cost = $this->valuationTotal();
        $selling = $this->valuationTotal(self::VALUATION_URL.'?method=selling');

        // 4 * (1000 - 600) and 1 * (10 - 3) are what the cost method takes off the selling price.
        self::assertEqualsWithDelta(4 * 400 + 7, $selling - $cost, 0.01);
        self::assertStringContainsString('whatever its purchase price', $this->client->getCrawler()->filter('[data-testid="report-stock-warning"]')->text());
        self::assertSame('selling', $this->methodOfTheActiveOption());
        self::assertStringNotContainsString('Purchase price', $this->client->getCrawler()->filter('[data-testid="report-stock-table"]')->text());
    }

    public function testTheMethodSurvivesThePaginationTheTabsAndTheCustomPeriod(): void
    {
        $this->assertPageRenders(self::VALUATION_URL.'?method=selling');
        self::assertStringContainsString('method=selling', (string) $this->client->getCrawler()->filter('[data-testid="report-tab-dormant"]')->attr('href'));

        $this->assertPageRenders(self::DORMANT_URL.'?method=selling');
        self::assertSame('selling', $this->methodOfTheActiveOption());
        self::assertStringContainsString('method=selling', (string) $this->client->getCrawler()->filter('[data-testid="report-tab-valuation"]')->attr('href'));
        self::assertSame('selling', $this->client->getCrawler()->filter('[data-testid="report-custom-period"] input[name="method"]')->attr('value'));

        $this->assertPageRenders(self::ROTATION_URL.'?method=selling');
        self::assertCount(0, $this->client->getCrawler()->filter('[data-testid="report-method-options"]'), 'The rotation values nothing: no method to choose.');
    }

    public function testEachTabOffersTheExportOfItsReport(): void
    {
        if (null === ExportQuery::create()->findOneByRef('thelia.export.stock_valuation')) {
            self::markTestSkipped('The core has no stock export.');
        }

        foreach ([self::VALUATION_URL, self::ROTATION_URL, self::DORMANT_URL] as $url) {
            $this->assertPageRenders($url);

            self::assertCount(1, $this->client->getCrawler()->filter('[data-testid="report-export-button"]'), $url);
        }
    }

    public function testAnUnknownMethodFallsBackToTheDefaultOne(): void
    {
        $this->assertPageRenders(self::VALUATION_URL.'?method=whatever');

        self::assertSame('cost', $this->methodOfTheActiveOption());
    }

    public function testTheTotalOfTheValuationCoversEveryPageAndNotThePageShown(): void
    {
        $before = $this->valuationTotal();
        for ($index = 0; $index < 27; ++$index) {
            $this->product('BULK'.$index, 10.0, 1);
        }

        $this->assertPageRenders(self::VALUATION_URL);

        self::assertCount(25, $this->client->getCrawler()->filter('[data-testid="report-stock-row"]'));
        self::assertEqualsWithDelta($before + 270, $this->valuationTotal(), 0.01);
    }

    public function testTheRotationCountsThePaidSalesOfThePeriodOnly(): void
    {
        $product = $this->product('ROTATING', 50.0, 8);
        $ref = $this->pse($product)->getRef();
        $this->order(OrderStatus::CODE_PAID, $ref, 4, '-2 days');
        $this->order(OrderStatus::CODE_NOT_PAID, $ref, 100, '-2 days');
        $this->order(OrderStatus::CODE_PAID, $ref, 100, '-200 days');

        $this->assertPageRenders(self::ROTATION_URL);

        $row = $this->rowOf('ROTATING');
        // 4 sold on an average stock of 8 + 4 / 2 = 10.
        self::assertStringContainsString('0,40', $row);
        self::assertStringContainsString('Estimate', $this->client->getCrawler()->filter('[data-testid="report-stock-note"]')->text());
    }

    public function testTheRotationOpensOnTheSlowestReferencesAndTheSortReverses(): void
    {
        $slow = $this->product('ROT-SLOW', 10.0, 40);
        $fast = $this->product('ROT-FAST', 10.0, 1);
        $this->order(OrderStatus::CODE_PAID, $this->pse($slow)->getRef(), 1, '-2 days');
        $this->order(OrderStatus::CODE_PAID, $this->pse($fast)->getRef(), 9, '-2 days');

        $this->assertPageRenders(self::ROTATION_URL);
        self::assertLessThan(strpos($this->rowsText(), 'ROT-FAST'), strpos($this->rowsText(), 'ROT-SLOW'));

        $this->assertPageRenders(self::ROTATION_URL.'?dir=desc');
        self::assertLessThan(strpos($this->rowsText(), 'ROT-SLOW'), strpos($this->rowsText(), 'ROT-FAST'));
        self::assertStringContainsString('dir=asc', (string) $this->client->getCrawler()->filter('[data-testid="sort-rotation"]')->attr('href'));
    }

    public function testTheRotationListsTheReferencesWithoutSaleAtZeroAndLeavesOutThoseWithNoStockEither(): void
    {
        $this->product('ROT-NEVER', 10.0, 7);
        $this->product('ROT-NEVER-EMPTY', 10.0, 0);
        $unpaid = $this->product('ROT-UNPAID', 10.0, 5);
        $this->order(OrderStatus::CODE_NOT_PAID, $this->pse($unpaid)->getRef(), 3, '-2 days');
        $sold = $this->product('ROT-SOLD', 10.0, 7);
        $this->order(OrderStatus::CODE_PAID, $this->pse($sold)->getRef(), 1, '-2 days');

        $this->assertPageRenders(self::ROTATION_URL);

        // No sale in the period: a rotation of zero, listed before the references that sold.
        self::assertStringContainsString('0,00', $this->rowOf('ROT-NEVER'));
        self::assertStringContainsString('0,00', $this->rowOf('ROT-UNPAID'));
        self::assertLessThan(strpos($this->rowsText(), 'ROT-SOLD'), strpos($this->rowsText(), 'ROT-NEVER'));
        // Nothing in stock and nothing sold: no stock turns over, the dormant tab is where it shows.
        self::assertStringNotContainsString('ROT-NEVER-EMPTY', $this->rowsText());
    }

    public function testTheDormantStockListsTheCombinationsWithoutSaleEvenWithAnEmptyStock(): void
    {
        $this->product('SLEEPING', 10.0, 7);
        $this->product('SLEEPING-EMPTY', 10.0, 0);
        $sold = $this->product('SELLING', 10.0, 7);
        $this->order(OrderStatus::CODE_PAID, $this->pse($sold)->getRef(), 1, '-2 days');

        $this->assertPageRenders(self::DORMANT_URL);

        $rows = $this->rowsText();
        self::assertStringContainsString('SLEEPING-EMPTY', $rows);
        self::assertStringContainsString('SLEEPING', $rows);
        self::assertStringNotContainsString('SELLING', $rows);
        // Each one carries its value, at the selling price here: 7 units at 10, then nothing in stock.
        self::assertStringContainsString('€70.00', $this->rowOf('SLEEPING'));
        self::assertStringContainsString('€0.00', $this->rowOf('SLEEPING-EMPTY'));
    }

    public function testTheScreenFollowsTheProductPermission(): void
    {
        $this->injector?->setAdmin($this->restricted([AdminResources::ORDER => [AccessManager::VIEW]]));
        foreach ([self::VALUATION_URL, self::ROTATION_URL, self::DORMANT_URL] as $url) {
            $this->client->request('GET', $url);
            self::assertSame(403, $this->client->getResponse()->getStatusCode(), $url);
        }

        $this->injector?->setAdmin($this->restricted([AdminResources::PRODUCT => [AccessManager::VIEW]]));
        $this->assertPageRenders(self::VALUATION_URL);
    }

    private function restricted(array $grants): Admin
    {
        $admin = $this->factory->restrictedAdmin($grants);
        $admin->eraseCredentials();

        return $admin;
    }

    private function product(string $ref, float $price, int $quantity): Product
    {
        return $this->factory->product(
            $this->factory->category(),
            $this->factory->taxRule(),
            Currency::getDefaultCurrency(),
            ['ref' => $ref, 'title' => 'Title '.$ref, 'basePrice' => $price, 'baseQuantity' => $quantity],
        );
    }

    private function pse(Product $product): ProductSaleElements
    {
        return ProductSaleElementsQuery::create()->filterByProductId($product->getId())->findOne($this->getPropelConnection());
    }

    private function order(string $statusCode, string $pseRef, int $quantity, string $when): void
    {
        $order = $this->factory->order($this->factory->customer($this->factory->customerTitle()), ['statusCode' => $statusCode]);
        $order->setCreatedAt(new \DateTimeImmutable($when))->save($this->getPropelConnection());
        $this->factory->orderProduct($order, ['quantity' => $quantity, 'productSaleElementsRef' => $pseRef]);
    }

    private function methodOfTheActiveOption(): string
    {
        return str_replace('report-method-', '', (string) $this->client->getCrawler()->filter('[data-testid="report-method-options"] a[aria-current="true"]')->attr('data-testid'));
    }

    private function valuationTotal(string $url = self::VALUATION_URL): float
    {
        $this->client->request('GET', $url);
        $text = $this->client->getCrawler()->filter('[data-testid="report-stock-total"]')->text();

        // Whatever the separators of the locale, the amount has two decimals.
        return (float) preg_replace('/\D/', '', $text) / 100;
    }

    private function rowsText(): string
    {
        return implode(' | ', $this->client->getCrawler()->filter('[data-testid="report-stock-row"]')->each(static fn ($row): string => $row->text('', true)));
    }

    private function rowOf(string $ref): string
    {
        foreach ($this->client->getCrawler()->filter('[data-testid="report-stock-row"]') as $row) {
            if (str_contains($row->textContent, $ref)) {
                return preg_replace('/\s+/u', ' ', $row->textContent) ?? '';
            }
        }

        self::fail($ref.' is not listed.');
    }
}
