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
use Symfony\Component\DomCrawler\Crawler;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Domain\Purchasing\Replenishment\OverstockCalculator;
use Thelia\Test\WebIntegrationTestCase;

/**
 * The overstock is the fourth tab of the stock report: same bar on both screens, no menu entry of its own.
 */
final class StockReportOverstockTabTest extends WebIntegrationTestCase
{
    use DrivesStockReportScreen;

    private const VALUATION_URL = '/admin/reports/stock/valuation';

    private const OVERSTOCK_URL = '/admin/reports/overstock';

    private const TABS = ['valuation', 'rotation', 'dormant', 'overstock'];

    public function testEveryStockTabOffersTheOverstockTabToAnAdministratorWhoMayOpenIt(): void
    {
        $this->skipWithoutOverstock();
        $this->restrictTo([AdminResources::PRODUCT => [AccessManager::VIEW]]);

        foreach ([self::VALUATION_URL, '/admin/reports/stock/rotation', '/admin/reports/stock/dormant'] as $url) {
            $crawler = $this->client->request('GET', $url);

            self::assertSame(200, $this->client->getResponse()->getStatusCode(), $url);
            self::assertSame(self::TABS, $this->tabKeys($crawler), $url);
            self::assertSame(self::OVERSTOCK_URL, $crawler->filter('[data-testid="report-tab-overstock"]')->attr('href'), $url);
            self::assertCount(0, $crawler->filter('[data-testid="report-stock-tabs"] a[aria-current="page"][data-testid="report-tab-overstock"]'), $url);
        }
    }

    public function testTheOverstockScreenShowsTheStockTabsWithTheOverstockOneActive(): void
    {
        $this->skipWithoutOverstock();
        $this->restrictTo([AdminResources::PRODUCT => [AccessManager::VIEW]]);

        $crawler = $this->client->request('GET', self::OVERSTOCK_URL);

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame(self::TABS, $this->tabKeys($crawler));
        $active = $crawler->filter('[data-testid="report-stock-tabs"] a[aria-current="page"]');
        self::assertCount(1, $active);
        self::assertSame('report-tab-overstock', $active->attr('data-testid'));
        self::assertStringContainsString('/admin/reports/stock/dormant', (string) $crawler->filter('[data-testid="report-tab-dormant"]')->attr('href'));
        self::assertSame('Stock report', trim($crawler->filter('h1')->text()));
        self::assertStringContainsString('Stock report', $crawler->filter('.breadcrumb')->text());
        self::assertCount(1, $crawler->filter('[data-testid="report-overstock"]'), 'the overstock screen itself is unchanged');
    }

    public function testTheExportButtonSitsAboveTheTabsOnEveryScreenOfTheReport(): void
    {
        $this->skipWithoutOverstock();

        foreach ([self::VALUATION_URL, self::OVERSTOCK_URL] as $url) {
            $crawler = $this->client->request('GET', $url);

            self::assertSame(200, $this->client->getResponse()->getStatusCode(), $url);
            self::assertCount(1, $crawler->filter('[data-testid="report-export-form"]'), $url);
            self::assertCount(
                1,
                $crawler->filterXPath('//*[@data-testid="report-stock-tabs"]/preceding::form[@data-testid="report-export-form"]'),
                $url.': the export comes before the tab bar',
            );
        }
    }

    public function testTheMenuHasNoOverstockEntryAndKeepsTheStockReportCurrentOnTheOverstockScreen(): void
    {
        $this->skipWithoutOverstock();
        $this->restrictTo([AdminResources::PRODUCT => [AccessManager::VIEW]]);

        $crawler = $this->client->request('GET', self::OVERSTOCK_URL);

        self::assertCount(0, $crawler->filter('[data-testid="bo-nav-overstock-report"]'));
        $stock = $crawler->filter('[data-testid="bo-nav-stock-report"]');
        self::assertCount(1, $stock);
        self::assertSame('page', $stock->attr('aria-current'));
    }

    public function testAnAdministratorWithoutTheProductRightReachesNeitherScreenNorTab(): void
    {
        $this->skipWithoutOverstock();
        $this->restrictTo([AdminResources::ORDER => [AccessManager::VIEW], AdminResources::PURCHASE_PRICE => [AccessManager::VIEW]]);

        foreach ([self::VALUATION_URL, self::OVERSTOCK_URL] as $url) {
            $crawler = $this->client->request('GET', $url);

            self::assertSame(403, $this->client->getResponse()->getStatusCode(), $url);
            self::assertCount(0, $crawler->filter('[data-testid="report-tab-overstock"]'), $url);
        }
    }

    public function testTheTabBarLeavesOutTheOverstockWhenTheAdministratorMayNotOpenIt(): void
    {
        $provider = static::getContainer()->get(StockReportProvider::class);

        self::assertSame(['valuation', 'rotation', 'dormant'], array_column($provider->tabs('valuation', null, [], false), 'key'));
        $tabs = $provider->tabs('overstock', null, [], true);
        self::assertSame(self::TABS, array_column($tabs, 'key'));
        self::assertSame([false, false, false, true], array_column($tabs, 'active'));
    }

    /**
     * @param array<string, list<string>> $grants
     */
    private function restrictTo(array $grants): void
    {
        $admin = $this->factory->restrictedAdmin($grants);
        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);
    }

    /**
     * @return list<string>
     */
    private function tabKeys(Crawler $crawler): array
    {
        return array_map(
            static fn (string $testId): string => str_replace('report-tab-', '', $testId),
            $crawler->filter('[data-testid="report-stock-tabs"] a')->each(static fn ($link): string => (string) $link->attr('data-testid')),
        );
    }

    private function skipWithoutOverstock(): void
    {
        if (!class_exists(OverstockCalculator::class)) {
            self::markTestSkipped('The core does not compute the overstock yet.');
        }
    }
}
