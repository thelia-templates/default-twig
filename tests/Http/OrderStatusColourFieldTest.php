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
use Thelia\Model\OrderStatusQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The colour of an order status is picked with a colour picker, in the creation window
 * and on the edit page.
 */
final class OrderStatusColourFieldTest extends WebIntegrationTestCase
{
    private AdminSessionInjector $injector;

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
        $admin = (new FixtureFactory($this->getPropelConnection()))->admin();
        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);
    }

    protected function tearDown(): void
    {
        if (isset($this->injector)) {
            $this->injector->clear();
        }

        parent::tearDown();
    }

    public function testTheCreationWindowOffersAColourPicker(): void
    {
        $crawler = $this->client->request('GET', '/admin/configuration/order-status');

        self::assertResponseStatusCodeSame(200);
        $field = $crawler->filter('input[name$="[color]"]');
        self::assertCount(1, $field);
        self::assertSame('color', $field->attr('type'));
    }

    public function testTheEditPageOffersAColourPicker(): void
    {
        $status = OrderStatusQuery::create()->findOne();
        self::assertNotNull($status);

        $crawler = $this->client->request('GET', '/admin/configuration/order-status/update/'.$status->getId());

        self::assertResponseStatusCodeSame(200);
        $field = $crawler->filter('input[name$="[color]"]');
        self::assertCount(1, $field);
        self::assertSame('color', $field->attr('type'));
    }
}
