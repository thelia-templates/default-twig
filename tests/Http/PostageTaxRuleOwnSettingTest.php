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
use Thelia\Model\ConfigQuery;
use Thelia\Model\ModuleQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * Configuration > Taxes, postage tax rule per delivery module: CustomDelivery keeps its rule in
 * the shop configuration, and its row says so while one is set.
 */
final class PostageTaxRuleOwnSettingTest extends WebIntegrationTestCase
{
    private const NOTICE = 'This module carries its own postage tax rule';

    private ?AdminSessionInjector $injector = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (ConfigQuery::read('active-admin-template') !== 'default-twig') {
            self::markTestSkipped('The Twig back-office is not the active admin template of the test shop: its routes are not registered.');
        }

        $module = ModuleQuery::create()->findOneByCode('CustomDelivery');
        if (null === $module) {
            self::markTestSkipped('CustomDelivery is not installed on the test shop.');
        }
        $module->setActivate(1)->save($this->getPropelConnection());

        $admin = (new FixtureFactory($this->getPropelConnection()))->admin();
        $admin->eraseCredentials();
        $this->injector = new AdminSessionInjector();
        $this->getService(EventDispatcherInterface::class)->addSubscriber($this->injector);
        $this->injector->setAdmin($admin);
    }

    protected function tearDown(): void
    {
        if (null !== $this->injector) {
            $this->getService(EventDispatcherInterface::class)->removeSubscriber($this->injector);
            $this->injector->clear();
        }

        ConfigQuery::resetCache();

        parent::tearDown();
    }

    public function testTheRowOfCustomDeliverySaysItHasItsOwnRuleOnlyWhenOneIsSet(): void
    {
        ConfigQuery::write('custom_delivery_taxe_rule', '0');
        self::assertStringNotContainsString(self::NOTICE, $this->customDeliveryRow());

        ConfigQuery::write('custom_delivery_taxe_rule', '1');
        self::assertStringContainsString(self::NOTICE, $this->customDeliveryRow());
    }

    private function customDeliveryRow(): string
    {
        $crawler = $this->client->request('GET', '/admin/configuration/taxes_rules');
        self::assertResponseIsSuccessful();

        return $crawler->filter('[data-testid="postage-tax-rule-row-CustomDelivery"]')->text();
    }
}
