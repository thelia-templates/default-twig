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
use Thelia\Model\Area;
use Thelia\Model\Category;
use Thelia\Model\ConfigQuery;
use Thelia\Model\Country;
use Thelia\Model\CountryArea;
use Thelia\Model\ExportQuery;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * One rule for the language of the back office: what the admin creates is written in the
 * language being edited, and every label of a list or a lookup reads in the language of
 * the interface, never in the default language of the shop.
 */
final class AdminLanguageRuleTest extends WebIntegrationTestCase
{
    private AdminSessionInjector $injector;

    private FixtureFactory $factory;

    private Lang $defaultLang;

    private Lang $otherLang;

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

        $admin = $this->factory->admin();
        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);

        $this->defaultLang = Lang::getDefaultLanguage();
        $other = LangQuery::create()->filterByByDefault(0)->filterByActive(1)->orderByLocale()->findOne();
        self::assertNotNull($other, 'The test shop has a single active language.');
        $this->otherLang = $other;
    }

    protected function tearDown(): void
    {
        if (isset($this->injector)) {
            $this->getService(EventDispatcherInterface::class)->removeSubscriber($this->injector);
            $this->injector->clear();
        }

        parent::tearDown();
    }

    public function testACategoryIsCreatedInTheEditLanguageWhateverTheInterfaceLanguage(): void
    {
        $crawler = $this->client->request('GET', '/admin/categories?lang='.$this->defaultLang->getCode().'&edit_language_id='.$this->otherLang->getId());

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame(
            $this->otherLang->getLocale(),
            $crawler->filter('input[name="thelia_category_creation[locale]"]')->attr('value'),
        );
    }

    public function testTheProductListReadsInTheLanguageOfTheInterface(): void
    {
        $this->productTitled('Default product title', 'Other product title');

        $this->client->request('GET', '/admin/products?lang='.$this->otherLang->getCode());

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString('Other product title', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('Default product title', (string) $this->client->getResponse()->getContent());
    }

    public function testTheModulePagesReadInTheLanguageOfTheInterface(): void
    {
        $module = $this->factory->paymentModule('I18nRuleModule');
        $module->setLocale($this->defaultLang->getLocale())->setTitle('Default module title')->save($this->getPropelConnection());
        $module->setLocale($this->otherLang->getLocale())->setTitle('Other module title')->save($this->getPropelConnection());

        $this->client->request('GET', '/admin/modules?lang='.$this->otherLang->getCode());
        self::assertStringContainsString('Other module title', (string) $this->client->getResponse()->getContent(), 'The module list.');

        $this->client->request('GET', '/admin/module/I18nRuleModule?lang='.$this->otherLang->getCode());
        self::assertStringContainsString('Other module title', (string) $this->client->getResponse()->getContent(), 'The module configuration page.');
        self::assertStringNotContainsString('Default module title', (string) $this->client->getResponse()->getContent());
    }

    public function testTheCurrencyListReadsInTheLanguageOfTheInterface(): void
    {
        $currency = $this->factory->currency(['code' => 'ZZZ']);
        $currency->setLocale($this->otherLang->getLocale())->setName('Other currency name')->save($this->getPropelConnection());
        // Last locale set stays on the pooled model: the page must not depend on it.
        $currency->setLocale($this->defaultLang->getLocale())->setName('Default currency name')->save($this->getPropelConnection());

        $this->client->request('GET', '/admin/configuration/currencies?lang='.$this->otherLang->getCode());

        self::assertStringContainsString('data-currency-name="Other currency name"', (string) $this->client->getResponse()->getContent());
    }

    public function testTheCurrencyListIsSortedInTheLanguageItIsReadIn(): void
    {
        $first = $this->factory->currency(['code' => 'ZZA']);
        $second = $this->factory->currency(['code' => 'ZZB']);
        foreach ([[$first, 'Zeta', 'Alpha'], [$second, 'Beta', 'Omega']] as [$currency, $defaultName, $otherName]) {
            $currency->setLocale($this->otherLang->getLocale())->setName($otherName)->save($this->getPropelConnection());
            $currency->setLocale($this->defaultLang->getLocale())->setName($defaultName)->save($this->getPropelConnection());
        }

        $this->client->request('GET', '/admin/configuration/currencies?order=name&direction=asc&lang='.$this->otherLang->getCode());
        $html = (string) $this->client->getResponse()->getContent();

        self::assertLessThan(strpos($html, 'data-currency-name="Omega"'), strpos($html, 'data-currency-name="Alpha"'), 'Alpha comes before Omega in the language of the page.');
    }

    public function testTheShippingZoneAndItsCountryFeedReadInTheLanguageOfTheInterface(): void
    {
        $country = $this->countryTitled('Default country title', 'Other country title');
        $area = (new Area())->setName('I18n rule zone');
        $area->save($this->getPropelConnection());
        (new CountryArea())->setAreaId($area->getId())->setCountryId($country->getId())->save($this->getPropelConnection());

        $this->client->request('GET', '/admin/configuration/shipping_configuration/update/'.$area->getId().'?lang='.$this->otherLang->getCode());
        self::assertStringContainsString('Other country title', (string) $this->client->getResponse()->getContent(), 'The zone page.');
        self::assertStringNotContainsString('Default country title', (string) $this->client->getResponse()->getContent());

        $this->client->request('GET', '/admin/configuration/countries/data?lang='.$this->otherLang->getCode());
        self::assertStringContainsString('Other country title', (string) $this->client->getResponse()->getContent(), 'The country feed.');
        self::assertStringNotContainsString('Default country title', (string) $this->client->getResponse()->getContent());
    }

    public function testTheCategoryTreeReadsInTheLanguageOfTheInterface(): void
    {
        $this->categoryTitled('Default tree title', 'Other tree title');

        $this->client->request('GET', '/admin/categories/tree?lang='.$this->otherLang->getCode());
        $page = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Other tree title', $page, 'The tree page.');
        self::assertStringNotContainsString('Default tree title', $page);

        $this->client->request('GET', '/admin/categories/tree-data?lang='.$this->otherLang->getCode());
        $feed = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Other tree title', $feed, 'The tree feed.');
        self::assertStringNotContainsString('Default tree title', $feed);
    }

    public function testTheCategoryTreeNeverShowsAnEmptyTitle(): void
    {
        $category = $this->factory->category();
        $category->setLocale($this->defaultLang->getLocale())->setTitle('Only in the default tree language')->save($this->getPropelConnection());
        $untitled = $this->factory->category();

        $this->client->request('GET', '/admin/categories/tree-data?lang='.$this->otherLang->getCode());
        $titles = array_column((array) json_decode((string) $this->client->getResponse()->getContent(), true), 'title', 'id');

        self::assertSame('Only in the default tree language', $titles[$category->getId()]);
        self::assertSame('#'.$untitled->getId(), $titles[$untitled->getId()]);
    }

    public function testTheCategoryListsOfTheProductScreenReadInTheLanguageOfTheInterface(): void
    {
        $this->categoryTitled('Default bulk title', 'Other bulk title');

        // The language being edited is the default one: the lookup still follows the interface.
        $crawler = $this->client->request('GET', '/admin/products?lang='.$this->otherLang->getCode().'&edit_language_id='.$this->defaultLang->getId());

        foreach (['#bulk-default-category', '#product-filter-category'] as $select) {
            self::assertStringContainsString('Other bulk title', $crawler->filter($select)->text(), $select);
            self::assertStringNotContainsString('Default bulk title', $crawler->filter($select)->text(), $select);
        }
    }

    public function testTheProfileListReadsInTheLanguageOfTheInterface(): void
    {
        $translated = $this->factory->profile(['title' => 'Default profile title']);
        $translated->setLocale($this->otherLang->getLocale())->setTitle('Other profile title')->save($this->getPropelConnection());
        $this->factory->profile(['title' => 'Only in the default language']);

        $this->client->request('GET', '/admin/configuration/profiles?lang='.$this->otherLang->getCode());
        $page = (string) $this->client->getResponse()->getContent();

        self::assertStringContainsString('Other profile title', $page);
        self::assertStringNotContainsString('Default profile title', $page);
        // No title in the language of the page: the one of the shop stands in, not the code.
        self::assertStringContainsString('Only in the default language', $page);
    }

    public function testTheCustomerSheetReadsItsListsInTheLanguageOfTheInterface(): void
    {
        $country = $this->countryTitled('Default sheet country', 'Other sheet country');
        $group = $this->factory->customerGroup(title: 'Default sheet group');
        $group->setLocale($this->otherLang->getLocale())->setTitle('Other sheet group')->save($this->getPropelConnection());
        $customer = $this->factory->customer($this->factory->customerTitle());
        $this->factory->address($customer, $country);
        $order = $this->factory->order($customer);
        $status = $order->getOrderStatus();
        $status->setLocale($this->defaultLang->getLocale())->setTitle('Default sheet status')->save($this->getPropelConnection());
        $status->setLocale($this->otherLang->getLocale())->setTitle('Other sheet status')->save($this->getPropelConnection());

        $this->client->request('GET', '/admin/customer/update?customer_id='.$customer->getId().'&lang='.$this->otherLang->getCode().'&edit_language_id='.$this->defaultLang->getId());
        $page = (string) $this->client->getResponse()->getContent();

        self::assertStringContainsString('Other sheet country', $page, 'The countries.');
        self::assertStringNotContainsString('Default sheet country', $page);
        self::assertStringContainsString('Other sheet group', $page, 'The groups.');
        self::assertStringNotContainsString('Default sheet group', $page);
        self::assertStringContainsString('Other sheet status', $page, 'The status of the orders.');
        self::assertStringNotContainsString('Default sheet status', $page);
    }

    public function testTheAddressPageReadsTheCountriesInTheLanguageOfTheInterface(): void
    {
        $country = $this->countryTitled('Default address country', 'Other address country');
        $customer = $this->factory->customer($this->factory->customerTitle());
        $address = $this->factory->address($customer, $country);

        $this->client->request('GET', '/admin/address/update?address_id='.$address->getId().'&lang='.$this->otherLang->getCode());
        $page = (string) $this->client->getResponse()->getContent();

        self::assertStringContainsString('Other address country', $page);
        self::assertStringNotContainsString('Default address country', $page);
    }

    public function testTheExportAndImportScreensReadInTheLanguageOfTheInterface(): void
    {
        $export = ExportQuery::create()->orderById()->findOne();
        self::assertNotNull($export, 'The test shop has no export.');
        $export->setLocale($this->defaultLang->getLocale())->setTitle('Default export title')->save($this->getPropelConnection());
        $export->setLocale($this->otherLang->getLocale())->setTitle('Other export title')->save($this->getPropelConnection());

        // The language being edited is the default one.
        $this->client->request('GET', '/admin/export?lang='.$this->otherLang->getCode().'&edit_language_id='.$this->defaultLang->getId());
        $page = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Other export title', $page, 'The export list.');
        self::assertStringNotContainsString('Default export title', $page);

        $this->client->request('GET', '/admin/export/'.$export->getId().'?lang='.$this->otherLang->getCode().'&edit_language_id='.$this->defaultLang->getId());
        self::assertStringContainsString('Other export title', (string) $this->client->getResponse()->getContent(), 'The export page.');
    }

    private function categoryTitled(string $defaultTitle, string $otherTitle): Category
    {
        $category = $this->factory->category();
        $category->setLocale($this->defaultLocaleCode())->setTitle($defaultTitle)->save($this->getPropelConnection());
        $category->setLocale($this->otherLang->getLocale())->setTitle($otherTitle)->save($this->getPropelConnection());

        return $category;
    }

    private function defaultLocaleCode(): string
    {
        return (string) $this->defaultLang->getLocale();
    }

    private function productTitled(string $defaultTitle, string $otherTitle): void
    {
        $product = $this->factory->product(
            $this->factory->category(),
            $this->factory->taxRule(),
            $this->factory->currency(),
            ['title' => $defaultTitle, 'locale' => $this->defaultLang->getLocale()],
        );
        $product->setLocale($this->otherLang->getLocale())->setTitle($otherTitle)->save($this->getPropelConnection());
    }

    private function countryTitled(string $defaultTitle, string $otherTitle): Country
    {
        $country = $this->factory->country(['isocode' => '998', 'isoalpha2' => 'ZZ', 'isoalpha3' => 'ZZZ']);
        $country->setLocale($this->defaultLang->getLocale())->setTitle($defaultTitle)->save($this->getPropelConnection());
        $country->setLocale($this->otherLang->getLocale())->setTitle($otherTitle)->save($this->getPropelConnection());

        return $country;
    }
}
