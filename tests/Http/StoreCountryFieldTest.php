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

use BackOfficeDefaultTwigBundle\Tests\Support\FillsStoreCountry;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Thelia\Model\ConfigQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The country of the shop under Configuration › Store: never chosen on the merchant's behalf.
 */
final class StoreCountryFieldTest extends WebIntegrationTestCase
{
    use FillsStoreCountry;

    private const COUNTRY_FIELD = 'thelia_configuration_store[store_country]';
    private const COUNTRY_SELECT = 'select[name="thelia_configuration_store[store_country]"]';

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

        // The state of a fresh install: no country saved.
        ConfigQuery::write('store_country', '');
        ConfigQuery::resetCache();
    }

    protected function tearDown(): void
    {
        if (isset($this->injector)) {
            $this->getService(EventDispatcherInterface::class)->removeSubscriber($this->injector);
            $this->injector->clear();
        }

        ConfigQuery::resetCache();

        parent::tearDown();
    }

    public function testWithoutASavedCountryTheEmptyChoiceIsTheSelectedOne(): void
    {
        $crawler = $this->client->request('GET', '/admin/configuration/store');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());

        $first = $crawler->filter(self::COUNTRY_SELECT.' option')->first();
        self::assertSame('', $first->attr('value'));
        self::assertSame('Choose a country', trim($first->text()));
        self::assertSame('', $crawler->filter('[data-testid="config-store-save-stay"]')->form()->getValues()[self::COUNTRY_FIELD]);
    }

    public function testTheStoreIsNotSavedUntilACountryIsChosen(): void
    {
        $crawler = $this->client->request('GET', '/admin/configuration/store');
        $form = $crawler->filter('[data-testid="config-store-save-stay"]')->form([
            'thelia_configuration_store[store_name]' => 'Test Store',
            'thelia_configuration_store[store_email]' => 'store@test.com',
            'thelia_configuration_store[store_notification_emails]' => 'store@test.com',
            'thelia_configuration_store[store_address1]' => '1 Main Street',
            'thelia_configuration_store[store_zipcode]' => '75001',
            'thelia_configuration_store[store_city]' => 'Paris',
        ]);

        $this->client->submit($form);

        self::assertSame(400, $this->client->getResponse()->getStatusCode(), 'The form is rejected: no country was chosen.');
        ConfigQuery::resetCache();
        self::assertEmpty(ConfigQuery::read('store_country'));
    }

    public function testASavedCountryStaysSelected(): void
    {
        $countryId = self::storeCountryField('FR')[self::COUNTRY_FIELD];
        ConfigQuery::write('store_country', $countryId);
        ConfigQuery::resetCache();

        $crawler = $this->client->request('GET', '/admin/configuration/store');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame($countryId, $crawler->filter(self::COUNTRY_SELECT.' option[selected]')->attr('value'));
    }
}
