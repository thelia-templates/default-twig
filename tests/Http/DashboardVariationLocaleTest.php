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

use Propel\Runtime\Propel;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Thelia\Model\ConfigQuery;
use Thelia\Model\OrderStatus;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The variation of a dashboard figure is written the way the language of the back office
 * writes a percentage: "12.5%" in English, "12,5 %" in French.
 */
final class DashboardVariationLocaleTest extends WebIntegrationTestCase
{
    private AdminSessionInjector $injector;

    protected function setUp(): void
    {
        parent::setUp();

        if (ConfigQuery::read('active-admin-template') !== 'default-twig') {
            self::markTestSkipped('The Twig back-office is not the active admin template of the test shop: its routes are not registered.');
        }

        $this->injector = new AdminSessionInjector();
        $this->getService(EventDispatcherInterface::class)->addSubscriber($this->injector);
        $admin = (new FixtureFactory($this->getPropelConnection()))->admin();
        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);
    }

    protected function tearDown(): void
    {
        if (isset($this->injector)) {
            $this->getService(EventDispatcherInterface::class)->removeSubscriber($this->injector);
            $this->injector->clear();
        }

        parent::tearDown();
    }

    public function testTheRevenueVariationFollowsTheEnglishTypography(): void
    {
        $this->revenueOf112Point5TodayAnd100Yesterday();

        self::assertSame('12.5%', $this->revenueVariation('en'));
    }

    public function testTheRevenueVariationFollowsTheFrenchTypographyInFrench(): void
    {
        $this->revenueOf112Point5TodayAnd100Yesterday();

        self::assertMatchesRegularExpression('/^12,5[\x{202F}\x{00A0} ]%$/u', $this->revenueVariation('fr'));
    }

    private function revenueOf112Point5TodayAnd100Yesterday(): void
    {
        $connection = Propel::getConnection();
        // The orders of the demo are not of the two periods: the two below are the only ones.
        $connection->exec("UPDATE `order` SET created_at = '2000-01-01 10:00:00'");
        $factory = new FixtureFactory($this->getPropelConnection());
        $customer = $factory->customer($factory->customerTitle());
        $factory->order($customer, ['statusCode' => OrderStatus::CODE_PAID, 'postage' => '112.5']);
        $yesterday = $factory->order($customer, ['statusCode' => OrderStatus::CODE_PAID, 'postage' => '100']);
        $connection->exec(\sprintf(
            "UPDATE `order` SET created_at = '%s' WHERE id = %d",
            (new \DateTimeImmutable('yesterday noon'))->format('Y-m-d H:i:s'),
            $yesterday->getId(),
        ));
    }

    private function revenueVariation(string $lang): string
    {
        $crawler = $this->client->request('GET', '/admin?period=today&lang='.$lang);
        self::assertResponseStatusCodeSame(200);

        return trim((string) preg_replace('/\s+/u', ' ', $crawler->filter('[data-testid="kpi-revenue"] .bo-kpi__delta')->text()));
    }
}
