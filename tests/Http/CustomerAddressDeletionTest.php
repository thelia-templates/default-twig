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
use Thelia\Model\Address;
use Thelia\Model\AddressQuery;
use Thelia\Model\ConfigQuery;
use Thelia\Model\Customer;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The addresses of a customer: the default one cannot be deleted, and the screen says so
 * instead of reloading as if the deletion had worked.
 */
final class CustomerAddressDeletionTest extends WebIntegrationTestCase
{
    private AdminSessionInjector $injector;

    private FixtureFactory $factory;

    protected function setUp(): void
    {
        parent::setUp();

        if (ConfigQuery::read('active-admin-template') !== 'default-twig') {
            self::markTestSkipped('The Twig back-office is not the active admin template of the test shop: its routes are not registered.');
        }

        Propel::disableInstancePooling();

        $this->injector = new AdminSessionInjector();
        $this->getService(EventDispatcherInterface::class)->addSubscriber($this->injector);

        $this->factory = new FixtureFactory($this->getPropelConnection());
        $admin = $this->factory->admin();
        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);
    }

    protected function tearDown(): void
    {
        Propel::enableInstancePooling();

        if (isset($this->injector)) {
            $this->getService(EventDispatcherInterface::class)->removeSubscriber($this->injector);
            $this->injector->clear();
        }

        parent::tearDown();
    }

    public function testTheDefaultAddressDoesNotOfferTheDeletion(): void
    {
        [$customer, $default, $other] = $this->customerWithTwoAddresses();

        $crawler = $this->client->request('GET', $this->editUrl($customer));

        $deletions = $crawler->filter('[data-bs-target="#address-delete-modal"]');
        self::assertCount(1, $deletions, 'Only the address that is not the default one offers the deletion.');
        self::assertSame((string) $other->getId(), $deletions->attr('data-address-id'), 'The deletion dialog is told which address to delete.');
        self::assertSame((string) $other->getId(), $crawler->filter('[data-bs-target="#address-set-default-modal"]')->attr('data-address-id'));
    }

    public function testDeletingTheDefaultAddressKeepsItAndSaysWhy(): void
    {
        [$customer, $default] = $this->customerWithTwoAddresses();

        $crawler = $this->client->request('GET', $this->editUrl($customer));
        $token = $crawler->filter('#address-delete-modal input[name="_token"]');
        self::assertGreaterThan(0, $token->count(), 'The deletion dialog carries its token.');

        $this->client->request('POST', '/admin/address/delete', [
            '_token' => (string) $token->attr('value'),
            'address_id' => (string) $default->getId(),
        ]);
        self::assertTrue($this->client->getResponse()->isRedirect());
        $crawler = $this->client->followRedirect();

        self::assertNotNull(AddressQuery::create()->findPk($default->getId()), 'The default address is still there.');
        $flash = $crawler->filter('[data-testid="bo-flash-danger"]');
        self::assertCount(1, $flash, 'The administrator is told that nothing was deleted.');
        self::assertStringContainsString('default', $flash->text());
    }

    public function testAnotherAddressIsStillDeleted(): void
    {
        [$customer, , $other] = $this->customerWithTwoAddresses();

        $crawler = $this->client->request('GET', $this->editUrl($customer));
        $token = (string) $crawler->filter('#address-delete-modal input[name="_token"]')->attr('value');

        $this->client->request('POST', '/admin/address/delete', ['_token' => $token, 'address_id' => (string) $other->getId()]);
        $crawler = $this->client->followRedirect();

        self::assertNull(AddressQuery::create()->findPk($other->getId()));
        self::assertCount(0, $crawler->filter('[data-testid="bo-flash-danger"]'));
    }

    /**
     * @return array{0: Customer, 1: Address, 2: Address}
     */
    private function customerWithTwoAddresses(): array
    {
        $customer = $this->factory->customer($this->factory->customerTitle());
        $default = $this->factory->address($customer);
        $default->setIsDefault(1)->save($this->getPropelConnection());
        $other = $this->factory->address($customer);

        return [$customer, $default, $other];
    }

    private function editUrl(Customer $customer): string
    {
        return '/admin/customer/update?customer_id='.$customer->getId();
    }
}
