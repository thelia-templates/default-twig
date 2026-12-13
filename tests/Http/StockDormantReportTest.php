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

use BackOfficeDefaultTwigBundle\Service\Report\StockReportProvider;
use BackOfficeDefaultTwigBundle\Tests\Support\DrivesStockReportScreen;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Thelia\Model\OrderStatus;
use Thelia\Model\Product;
use Thelia\Test\WebIntegrationTestCase;

/**
 * The dormant tab of "Reports > Stock": the references without any sale for N days, 180 by default.
 */
final class StockDormantReportTest extends WebIntegrationTestCase
{
    use DrivesStockReportScreen;

    private const VALUATION_URL = '/admin/reports/stock/valuation';

    // Literal on purpose: the page size is the contract (FR-016), not the constant the code under test defines.
    private const PER_PAGE = 25;

    private const DORMANT_URL = '/admin/reports/stock/dormant';

    public function testWithoutParameterTheDormantPeriodIsOneHundredAndEightyDays(): void
    {
        $this->sell($this->product('DOR-D60', 10.0, 3), 60);
        $this->sell($this->product('DOR-D170', 10.0, 3), 170);
        $this->sell($this->product('DOR-D190', 10.0, 3), 190);

        $refs = $this->dormantRefs();

        self::assertNotContains('DOR-D60', $refs);
        self::assertNotContains('DOR-D170', $refs);
        self::assertContains('DOR-D190', $refs);
    }

    public function testASaleInAStatusEquivalentToPaidIsASaleForTheDormantStock(): void
    {
        $this->factory->orderStatus(['code' => 'dor_custom', 'equivalentCode' => OrderStatus::CODE_PAID]);
        $this->sell($this->product('DOR-PARTIAL', 10.0, 3), 1, 'partially_shipped');
        $this->sell($this->product('DOR-CUSTOM', 10.0, 3), 1, 'dor_custom');
        $this->sell($this->product('DOR-UNPAID', 10.0, 3), 1, OrderStatus::CODE_NOT_PAID);

        $refs = $this->dormantRefs();

        self::assertNotContains('DOR-PARTIAL', $refs);
        self::assertNotContains('DOR-CUSTOM', $refs);
        self::assertContains('DOR-UNPAID', $refs, 'an unpaid order is not a sale');
    }

    public function testTwoCombinationsSharingAReferenceDoNotShareTheirSales(): void
    {
        $this->sell($this->product('DOR-TWIN', 10.0, 3), 1);
        $twin = $this->product('DOR-TWIN-OTHER', 10.0, 3);
        $this->pse($twin)->setRef('DOR-TWIN')->save($this->getPropelConnection());

        $refs = $this->dormantRefs();

        self::assertSame(1, \count(array_keys($refs, 'DOR-TWIN', true)), 'the twin that sold nothing is dormant, the one that sold is not');
    }

    public function testABundleIsNotListed(): void
    {
        $this->product('DOR-BUNDLE', 10.0, 3)->setIsBundle(1)->save($this->getPropelConnection());
        $this->product('DOR-PLAIN', 10.0, 3);

        $refs = $this->dormantRefs();

        self::assertContains('DOR-PLAIN', $refs);
        self::assertNotContains('DOR-BUNDLE', $refs, 'the stock of a bundle is the one of its components');
    }

    public function testAReferenceSoldYesterdayIsNotDormant(): void
    {
        $this->sell($this->product('DOR-YESTERDAY', 10.0, 3), 1);

        self::assertNotContains('DOR-YESTERDAY', $this->dormantRefs());
    }

    public function testAReferenceWithoutSaleSinceTwoHundredDaysIsListedWithItsQuantityAndValue(): void
    {
        // AC-005, FR-010: 4 units at the selling price of 10.
        $this->sell($this->product('DOR-D200', 10.0, 4), 200);

        $this->assertPageRenders(self::DORMANT_URL.'?method=selling&page='.$this->pageOf('DOR-D200', '?method=selling'));

        self::assertSame('4', $this->quantityOf('DOR-D200'));
        self::assertEqualsWithDelta(40.0, $this->valueOf('DOR-D200'), 0.01);
    }

    public function testAnEmptyStockMayBeListed(): void
    {
        // AC-008
        $this->product('DOR-EMPTY', 10.0, 0);

        self::assertContains('DOR-EMPTY', $this->dormantRefs());
    }

    public function testAVirtualProductIsNotListed(): void
    {
        // AC-009
        $virtual = $this->product('DOR-VIRTUAL', 10.0, 3);
        $virtual->setVirtual(1)->save($this->getPropelConnection());
        $this->product('DOR-REAL', 10.0, 3);

        $refs = $this->dormantRefs();

        self::assertContains('DOR-REAL', $refs);
        self::assertNotContains('DOR-VIRTUAL', $refs);
    }

    public function testThirtyDaysChangesTheList(): void
    {
        // Sold 60 days ago: dormant over 30 days, not over the default 180.
        $this->sell($this->product('DOR-D60-N30', 10.0, 3), 60);

        self::assertNotContains('DOR-D60-N30', $this->dormantRefs());
        self::assertContains('DOR-D60-N30', $this->dormantRefs('?days=30'));
    }

    #[DataProvider('outOfBoundsDays')]
    public function testADaysValueOutOfBoundsFallsBackToOneHundredAndEighty(string $days): void
    {
        $this->sell($this->product('DOR-BOUNDS-60', 10.0, 3), 60);
        $this->sell($this->product('DOR-BOUNDS-190', 10.0, 3), 190);

        $refs = $this->dormantRefs('?days='.$days);

        self::assertNotContains('DOR-BOUNDS-60', $refs);
        self::assertContains('DOR-BOUNDS-190', $refs);

        $this->client->request('GET', self::DORMANT_URL.'?days='.$days);
        $notice = $this->client->getCrawler()->filter('[data-testid="report-days-refused"]');
        self::assertCount(1, $notice, 'the merchant is told the value was replaced');
        self::assertStringContainsString('between 1 and 3650: 180 days applied', $notice->text());
    }

    public function testAValidNumberOfDaysOrNoneShowsNoWarning(): void
    {
        foreach (['', '?days=30'] as $query) {
            $this->client->request('GET', self::DORMANT_URL.$query);
            self::assertCount(0, $this->client->getCrawler()->filter('[data-testid="report-days-refused"]'), $query);
        }
    }

    public function testTheMaximumOfThreeThousandSixHundredAndFiftyDaysIsAccepted(): void
    {
        // Sold 190 days ago: dormant over the default 180, not over 3650.
        $this->sell($this->product('DOR-MAX-190', 10.0, 3), 190);

        self::assertContains('DOR-MAX-190', $this->dormantRefs());
        self::assertNotContains('DOR-MAX-190', $this->dormantRefs('?days=3650'));
    }

    public function testTheMinimumOfOneDayIsAccepted(): void
    {
        // Over 1 day: sold 2 days ago is dormant, sold today is not. Over the default 180 neither is.
        $this->sell($this->product('DOR-MIN-2', 10.0, 3), 2);
        $this->sell($this->product('DOR-MIN-0', 10.0, 3), 0);

        $refs = $this->dormantRefs('?days=1');

        self::assertContains('DOR-MIN-2', $refs);
        self::assertNotContains('DOR-MIN-0', $refs);
        self::assertNotContains('DOR-MIN-2', $this->dormantRefs());
    }

    public function testTheDormantTabOffersADaysFieldAndTheRotationAPeriodSelector(): void
    {
        $this->assertPageRenders(self::DORMANT_URL);
        self::assertSame('180', $this->client->getCrawler()->filter('[data-testid="report-days"]')->attr('value'));
        self::assertCount(0, $this->client->getCrawler()->filter('[data-testid="report-period-options"]'));

        $this->assertPageRenders(self::DORMANT_URL.'?days=30');
        self::assertSame('30', $this->client->getCrawler()->filter('[data-testid="report-days"]')->attr('value'));

        $this->assertPageRenders('/admin/reports/stock/rotation');
        self::assertCount(1, $this->client->getCrawler()->filter('[data-testid="report-period-options"]'));
        self::assertCount(0, $this->client->getCrawler()->filter('[data-testid="report-days"]'));

        $this->assertPageRenders(self::VALUATION_URL);
        self::assertCount(0, $this->client->getCrawler()->filter('[data-testid="report-period-options"]'));
        self::assertCount(0, $this->client->getCrawler()->filter('[data-testid="report-days"]'));
    }

    public function testTheExportFormCarriesTheDaysOfTheScreen(): void
    {
        // AC-007: the file is the screen, so the export is given the same N as the screen.
        $this->assertPageRenders(self::DORMANT_URL.'?days=30');
        self::assertSame('30', $this->client->getCrawler()->filter('[data-testid="report-export-form"] input[name="filters[days]"]')->attr('value'));

        $this->assertPageRenders(self::DORMANT_URL);
        self::assertSame('180', $this->client->getCrawler()->filter('[data-testid="report-export-form"] input[name="filters[days]"]')->attr('value'));

        $this->assertPageRenders('/admin/reports/stock/rotation');
        self::assertCount(0, $this->client->getCrawler()->filter('input[name="filters[days]"]'));
    }

    public function testThePaginationKeepsTheDormantPeriod(): void
    {
        // Without any sale every reference is dormant: 26 of them make a second page.
        for ($index = 0; $index < StockReportProvider::PER_PAGE + 1; ++$index) {
            $this->product('DOR-PAGE-'.$index, 10.0, 1);
        }

        $this->assertPageRenders(self::DORMANT_URL.'?days=30');
        $links = $this->client->getCrawler()->filter('[data-testid="report-pagination"] a[href]')->each(static fn ($link): string => (string) $link->attr('href'));

        self::assertNotSame([], $links);
        foreach ($links as $link) {
            self::assertStringContainsString('days=30', $link);
        }
    }

    public function testThePagesHoldTwentyFiveRowsAndTheOffsetSkipsExactlyThePreviousPages(): void
    {
        // FR-016: LIMIT 25 OFFSET (page - 1) * 25. Without any sale every reference is dormant.
        $fixtures = [];
        for ($index = 0; $index < self::PER_PAGE + 2; ++$index) {
            $fixtures[] = $this->product('DOR-PG-'.$index, 10.0, 1)->getRef();
        }

        $first = $this->refsOfPage(self::DORMANT_URL, 1);
        $second = $this->refsOfPage(self::DORMANT_URL, 2);

        self::assertCount(self::PER_PAGE, $first);
        self::assertNotSame([], $second);
        self::assertLessThanOrEqual(self::PER_PAGE, \count($second));
        self::assertSame([], array_intersect($first, $second));

        // No row is skipped between two pages: every fixture is on one of the pages.
        $listed = [];
        for ($page = 1; $page <= 400; ++$page) {
            $refs = $this->refsOfPage(self::DORMANT_URL, $page);
            $listed = [...$listed, ...$refs];
            if (\count($refs) < self::PER_PAGE) {
                break;
            }
        }
        self::assertSame([], array_diff($fixtures, $listed));
        self::assertSame(array_values(array_unique($listed)), $listed);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function outOfBoundsDays(): iterable
    {
        yield 'zero' => ['0'];
        yield 'above the maximum' => ['3651'];
        yield 'not numeric' => ['abc'];
    }

    /**
     * Every reference of every page: the fixtures sort by quantity, so an empty stock is on the last page.
     *
     * @return list<string>
     */
    private function dormantRefs(string $query = ''): array
    {
        $refs = [];
        for ($page = 1; $page <= 40; ++$page) {
            $this->assertPageRenders(self::DORMANT_URL.$this->withPage($query, $page));
            $pageRefs = $this->client->getCrawler()->filter('[data-testid="report-stock-row"] td:first-child code')->each(static fn ($code): string => $code->text('', true));
            if ([] === $pageRefs) {
                break;
            }
            $refs = [...$refs, ...$pageRefs];
        }

        return $refs;
    }

    /**
     * @return list<string>
     */
    private function refsOfPage(string $url, int $page): array
    {
        $this->assertPageRenders($url.(str_contains($url, '?') ? '&' : '?').'page='.$page);

        return $this->client->getCrawler()->filter('[data-testid="report-stock-row"] td:first-child code')->each(static fn ($code): string => $code->text('', true));
    }

    private function quantityOf(string $ref): string
    {
        foreach ($this->client->getCrawler()->filter('[data-testid="report-stock-row"]') as $row) {
            if (str_contains($row->textContent, $ref)) {
                return (new Crawler($row))->filter('td:nth-child(3)')->text('', true);
            }
        }

        self::fail($ref.' is not listed.');
    }

    private function pageOf(string $ref, string $query): int
    {
        for ($page = 1; $page <= 40; ++$page) {
            $this->assertPageRenders(self::DORMANT_URL.$this->withPage($query, $page));
            foreach ($this->client->getCrawler()->filter('[data-testid="report-stock-row"] td:first-child code') as $code) {
                if ($ref === trim($code->textContent)) {
                    return $page;
                }
            }
        }

        self::fail($ref.' is not listed.');
    }

    private function withPage(string $query, int $page): string
    {
        return ('' === $query ? '?' : $query.'&').'page='.$page;
    }

    private function sell(Product $product, int $daysAgo, string $statusCode = OrderStatus::CODE_PAID): void
    {
        $order = $this->factory->order($this->factory->customer($this->factory->customerTitle()), ['statusCode' => $statusCode]);
        // A whole second: MySQL rounds the microseconds Propel sends, so an order of "now" could land one second
        // after the end of the window the screen reads, which is cut to the second.
        $soldAt = new \DateTimeImmutable("-{$daysAgo} days");
        $order->setCreatedAt($soldAt->setTime((int) $soldAt->format('H'), (int) $soldAt->format('i'), (int) $soldAt->format('s')))->save($this->getPropelConnection());
        $this->factory->orderProduct($order, ['quantity' => 1, 'productSaleElementsRef' => $this->pse($product)->getRef(), 'productSaleElementsId' => $this->pse($product)->getId()]);
    }
}
