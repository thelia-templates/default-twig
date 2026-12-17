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

use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Thelia\Model\ConfigQuery;
use Thelia\Model\Sale;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The sales list tells a sale reserved for customer groups from one that nobody can see.
 */
final class SaleListGroupAudienceTest extends WebIntegrationTestCase
{
    private AdminSessionInjector $injector;

    private FixtureFactory $factory;

    protected function setUp(): void
    {
        parent::setUp();

        if (ConfigQuery::read('active-admin-template') !== 'default-twig') {
            self::markTestSkipped(
                'The Twig back-office is not the active admin template of the test shop: its routes are not registered.',
            );
        }

        $this->injector = new AdminSessionInjector();
        $this->getService(EventDispatcherInterface::class)->addSubscriber($this->injector);
        $this->factory = new FixtureFactory($this->getPropelConnection());
    }

    protected function tearDown(): void
    {
        if (isset($this->injector)) {
            $this->injector->clear();
        }

        parent::tearDown();
    }

    public function testASaleReservedForGroupsIsNotFlaggedAsReservedForNobody(): void
    {
        $forGroups = $this->factory->sale(['audienceMode' => Sale::AUDIENCE_MODE_CUSTOMER_GROUPS]);
        $this->factory->saleCustomerGroup($forGroups, $this->factory->customerGroup());
        $this->factory->saleCustomerGroup($forGroups, $this->factory->customerGroup());
        $forNoGroup = $this->factory->sale(['audienceMode' => Sale::AUDIENCE_MODE_CUSTOMER_GROUPS]);

        $admin = $this->factory->admin();
        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);

        $crawler = $this->client->request('GET', '/admin/sales');

        self::assertResponseStatusCodeSame(200);

        $badge = $crawler->filter('[data-testid="sale-reserved-badge-'.$forGroups->getId().'"]');
        self::assertCount(1, $badge);
        self::assertStringNotContainsString('bg-danger', (string) $badge->attr('class'), 'A sale with groups is not an alert.');
        self::assertStringContainsString('2', $badge->text(), 'The badge counts the groups.');
        self::assertStringContainsString('group', $badge->text());

        $empty = $crawler->filter('[data-testid="sale-reserved-badge-'.$forNoGroup->getId().'"]');
        self::assertCount(1, $empty);
        self::assertStringContainsString('bg-danger', (string) $empty->attr('class'), 'A sale left with no group still is an alert.');
    }
}
