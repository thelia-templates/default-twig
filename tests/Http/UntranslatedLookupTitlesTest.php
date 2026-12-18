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
use Thelia\Core\Template\TemplateDefinition;
use Thelia\Model\AddressQuery;
use Thelia\Model\CatalogPriceRule;
use Thelia\Model\Category;
use Thelia\Model\ConfigQuery;
use Thelia\Model\Country;
use Thelia\Model\Currency;
use Thelia\Model\Hook;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Model\ModuleHook;
use Thelia\Model\State;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The lookup lists are read in the language of the interface, and many of their rows have no title in it.
 * The countries and states of a customer or an address: they must still be listed, each under a label of its own,
 * or a state cannot be saved and a country cannot be picked.
 */
final class UntranslatedLookupTitlesTest extends WebIntegrationTestCase
{
    private AdminSessionInjector $injector;

    private FixtureFactory $factory;

    private Lang $defaultLang;

    private Lang $otherLang;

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

    public function testACountryWithoutATitleInTheInterfaceLanguageIsStillListed(): void
    {
        $country = $this->factory->country(['isocode' => '997', 'isoalpha2' => 'ZY', 'isoalpha3' => 'ZYY']);
        $country->setLocale($this->defaultLang->getLocale())->setTitle('Only in the default language')->save($this->getPropelConnection());
        $address = $this->factory->address($this->factory->customer($this->factory->customerTitle()), $country);

        $crawler = $this->client->request('GET', '/admin/address/update?address_id='.$address->getId().'&lang='.$this->otherLang->getCode());

        $labels = $crawler->filter('select[name$="[country]"] option')->each(static fn ($option): string => trim($option->text()));
        self::assertContains('Only in the default language', $labels);
    }

    public function testAnAddressWithAStateThatHasNoTitleInTheInterfaceLanguageCanBeSaved(): void
    {
        $country = $this->factory->country(['isocode' => '998', 'isoalpha2' => 'ZZ', 'isoalpha3' => 'ZZZ']);
        $country->setLocale($this->defaultLang->getLocale())->setTitle('Zedland')->save($this->getPropelConnection());
        $this->stateOf($country, 'ZA', 'State only in the default language');
        $withoutTitleB = $this->stateOf($country, 'ZB', null);
        $address = $this->factory->address($this->factory->customer($this->factory->customerTitle()), $country);

        $crawler = $this->client->request('GET', '/admin/address/update?address_id='.$address->getId().'&lang='.$this->otherLang->getCode());
        $labels = $crawler->filter('select[name$="[state]"] option')->each(static fn ($option): string => trim($option->text()));
        self::assertContains('State only in the default language', $labels);
        self::assertContains('ZB', $labels, 'A state with no title anywhere shows its code.');

        // Setting a value no option carries makes the crawler refuse the form.
        $form = $crawler->filter('form[name="thelia_address_update"]')->form();
        $form['thelia_address_update[state]'] = (string) $withoutTitleB->getId();
        $this->client->submit($form);

        self::assertSame($withoutTitleB->getId(), AddressQuery::create()->findPk($address->getId())?->getStateId());
    }

    public function testTheOrderAddressModalListsTheCountriesAndStatesThatHaveNoTitleInTheInterfaceLanguage(): void
    {
        $country = $this->factory->country(['isocode' => '995', 'isoalpha2' => 'ZX', 'isoalpha3' => 'ZXX']);
        $country->setLocale($this->defaultLang->getLocale())->setTitle('Order only in the default language')->save($this->getPropelConnection());
        $withTitle = $this->stateOf($country, 'XA', 'Order state only in the default language');
        $withoutTitle = $this->stateOf($country, 'XB', null);
        $order = $this->factory->order();

        $crawler = $this->client->request('GET', '/admin/order/update/'.$order->getId().'?lang='.$this->otherLang->getCode());

        $labels = $crawler->filter('#order-address-country option')->each(static fn ($option): string => trim($option->text()));
        self::assertContains('Order only in the default language', $labels);

        $states = json_decode((string) $crawler->filter('[data-bo-order-address-modal-states-value]')->attr('data-bo-order-address-modal-states-value'), true);
        $titles = array_column($states, 'title', 'id');
        self::assertSame('Order state only in the default language', $titles[$withTitle->getId()]);
        self::assertSame('XB', $titles[$withoutTitle->getId()]);
        self::assertSame(array_unique($titles), $titles, 'No two states share a label.');
    }

    public function testTheStoreCountryListContainsACountryWithoutATitleInTheInterfaceLanguage(): void
    {
        $country = $this->factory->country(['isocode' => '994', 'isoalpha2' => 'ZW', 'isoalpha3' => 'ZWW']);
        $country->setLocale($this->defaultLang->getLocale())->setTitle('Store only in the default language')->save($this->getPropelConnection());

        $crawler = $this->client->request('GET', '/admin/configuration/store?lang='.$this->otherLang->getCode());

        $labels = $crawler->filter('select[name="thelia_configuration_store[store_country]"] option')->each(static fn ($option): string => trim($option->text()));
        self::assertContains('Store only in the default language', $labels);
    }

    public function testTheStateScreensListACountryWithoutATitleInTheInterfaceLanguage(): void
    {
        $country = $this->factory->country(['isocode' => '993', 'isoalpha2' => 'ZV', 'isoalpha3' => 'ZVV']);
        $country->setLocale($this->defaultLang->getLocale())->setTitle('States only in the default language')->save($this->getPropelConnection());

        $crawler = $this->client->request('GET', '/admin/configuration/states?lang='.$this->otherLang->getCode());

        $labels = $crawler->filter('#state-country-filter option, select[name$="[country]"] option')->each(static fn ($option): string => trim($option->text()));
        self::assertContains('States only in the default language', $labels);
        self::assertGreaterThan(1, \count(array_filter($labels, static fn (string $label): bool => $label === 'States only in the default language')), 'The filter and the create form both list it.');
    }

    public function testTheSaleScreenListsReadInTheInterfaceLanguageWithAFallback(): void
    {
        $default = (string) $this->defaultLang->getLocale();
        $other = (string) $this->otherLang->getLocale();
        $both = $this->categoryTitled('Sale category default', 'Sale category other');
        $onlyDefault = $this->categoryTitled('Sale category only default', null);
        $untitled = $this->categoryTitled(null, null);
        $taxRule = $this->factory->taxRule();
        $currency = Currency::getDefaultCurrency();

        $translated = $this->factory->product($both, $taxRule, $currency, ['ref' => 'SALE-BOTH', 'title' => 'Sale product default', 'locale' => $default]);
        $translated->setLocale($other)->setTitle('Sale product other')->save($this->getPropelConnection());
        $this->factory->product($both, $taxRule, $currency, ['ref' => 'SALE-DEFAULT', 'title' => 'Sale product only default', 'locale' => $default]);
        $untitledProduct = $this->factory->product($both, $taxRule, $currency, ['ref' => 'SALE-NONE']);
        $sale = $this->factory->sale(['locale' => $default]);
        foreach ([$translated, $untitledProduct] as $product) {
            $this->factory->saleProduct($sale, $product);
        }

        $crawler = $this->client->request('GET', '/admin/sale/update/'.$sale->getId().'?lang='.$this->otherLang->getCode().'&edit_language_id='.$this->defaultLang->getId());
        $categories = $crawler->filter('#sale-categories option')->each(static fn ($option): string => trim($option->text()));
        self::assertContains('Sale category other', $categories);
        self::assertNotContains('Sale category default', $categories);
        self::assertContains('Sale category only default', $categories);
        self::assertContains('#'.$untitled->getId(), $categories);
        $selected = $crawler->filter('[data-sale-product-row] label')->each(static fn ($label): string => preg_replace('/\s+/', ' ', trim($label->text())));
        self::assertContains('SALE-BOTH Sale product other', $selected);
        self::assertContains('SALE-NONE SALE-NONE', $selected, 'A product with no title anywhere shows its reference.');

        $this->client->request('GET', '/admin/sales/products-by-categories.json?categories='.$both->getId().'&lang='.$this->otherLang->getCode());
        $titles = array_column((array) json_decode((string) $this->client->getResponse()->getContent(), true)['products'], 'title', 'ref');
        self::assertSame('Sale product other', $titles['SALE-BOTH']);
        self::assertSame('Sale product only default', $titles['SALE-DEFAULT']);
        self::assertSame('SALE-NONE', $titles['SALE-NONE']);

        $attribute = $this->factory->attribute(['locale' => $default, 'title' => 'Sale attribute default']);
        $attribute->setLocale($other)->setTitle('Sale attribute other')->save($this->getPropelConnection());
        $withBoth = $this->factory->attributeAv($attribute, ['locale' => $default, 'title' => 'Sale value default']);
        $withBoth->setLocale($other)->setTitle('Sale value other')->save($this->getPropelConnection());
        $withDefault = $this->factory->attributeAv($attribute, ['locale' => $default, 'title' => 'Sale value only default']);
        foreach ([$withBoth, $withDefault] as $value) {
            $this->factory->attributeCombination($this->factory->productSaleElement($translated), $value);
        }

        $crawler = $this->client->request('GET', '/admin/sales/product-attributes/'.$translated->getId().'?lang='.$this->otherLang->getCode());
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Sale attribute other', $html);
        self::assertStringNotContainsString('Sale attribute default', $html);
        $values = $crawler->filter('.form-check-label')->each(static fn ($label): string => trim($label->text()));
        self::assertContains('Sale value other', $values);
        self::assertContains('Sale value only default', $values);
        self::assertNotContains('Sale value default', $values);
    }

    public function testTheCatalogPriceRuleScreenListsReadInTheInterfaceLanguageWithAFallback(): void
    {
        $default = (string) $this->defaultLang->getLocale();
        $other = (string) $this->otherLang->getLocale();
        $both = $this->categoryTitled('Rule category default', 'Rule category other');
        $this->categoryTitled('Rule category only default', null);
        $untitled = $this->categoryTitled(null, null);
        $brand = $this->factory->brand(['locale' => $default, 'title' => 'Rule brand default']);
        $brand->setLocale($other)->setTitle('Rule brand other')->save($this->getPropelConnection());
        $this->factory->brand(['locale' => $default, 'title' => 'Rule brand only default']);
        $template = $this->factory->template(['locale' => $default, 'name' => 'Rule template default']);
        $template->setLocale($other)->setName('Rule template other')->save($this->getPropelConnection());
        $feature = $this->factory->feature(['locale' => $default, 'title' => 'Rule feature default']);
        $feature->setLocale($other)->setTitle('Rule feature other')->save($this->getPropelConnection());
        $featureValue = $this->factory->featureAv($feature, ['locale' => $default, 'title' => 'Rule feature value default']);
        $featureValue->setLocale($other)->setTitle('Rule feature value other')->save($this->getPropelConnection());
        $this->factory->featureAv($feature, ['locale' => $default, 'title' => 'Rule feature value only default']);
        $product = $this->factory->product($both, $this->factory->taxRule(), Currency::getDefaultCurrency(), ['ref' => 'RULE-NONE']);
        $rule = $this->factory->catalogPriceRule(['locale' => $default]);
        $this->factory->catalogPriceRuleCriterion($rule, CatalogPriceRule::CRITERION_PRODUCT, (int) $product->getId());

        $crawler = $this->client->request('GET', '/admin/catalog-price-rule/update/'.$rule->getId().'?lang='.$this->otherLang->getCode().'&edit_language_id='.$this->defaultLang->getId());
        $options = static fn (string $select) => $crawler->filter('[data-testid="'.$select.'"] option')->each(static fn ($option): string => trim($option->text()));

        $categories = $options('catalog-price-rule-criteria-category');
        self::assertContains('Rule category other', $categories);
        self::assertNotContains('Rule category default', $categories);
        self::assertContains('Rule category only default', $categories);
        self::assertContains('#'.$untitled->getId(), $categories);
        $brands = $options('catalog-price-rule-criteria-brand');
        self::assertContains('Rule brand other', $brands);
        self::assertNotContains('Rule brand default', $brands);
        self::assertContains('Rule brand only default', $brands);
        $templates = $options('catalog-price-rule-criteria-template');
        self::assertContains('Rule template other', $templates);
        self::assertNotContains('Rule template default', $templates);
        $features = $options('catalog-price-rule-criteria-feature-av');
        self::assertContains('Rule feature value other', $features);
        self::assertNotContains('Rule feature value default', $features);
        self::assertContains('Rule feature value only default', $features);
        $groups = $crawler->filter('[data-testid="catalog-price-rule-criteria-feature-av"] optgroup')->each(static fn ($group): string => (string) $group->attr('label'));
        self::assertContains('Rule feature other', $groups);
        self::assertNotContains('Rule feature default', $groups);
        self::assertStringContainsString('RULE-NONE', $crawler->filter('[data-testid="catalog-price-rule-product-check-'.$product->getId().'"]')->ancestors()->first()->text(), 'A named product with no title shows its reference.');

        $this->client->request('GET', '/admin/catalog-price-rule/products-by-categories.json?categories='.$both->getId().'&lang='.$this->otherLang->getCode());
        $titles = array_column((array) json_decode((string) $this->client->getResponse()->getContent(), true)['products'], 'title', 'ref');
        self::assertSame('RULE-NONE', $titles['RULE-NONE']);
    }

    public function testTheFolderScreensReadInTheInterfaceLanguageWithAFallback(): void
    {
        $default = (string) $this->defaultLang->getLocale();
        $other = (string) $this->otherLang->getLocale();
        $lang = 'lang='.$this->otherLang->getCode();
        $parent = $this->factory->folder(0, ['locale' => $default, 'title' => 'Parent folder default']);
        $parent->setLocale($other)->setTitle('Parent folder other')->save($this->getPropelConnection());
        $both = $this->factory->folder((int) $parent->getId(), ['locale' => $default, 'title' => 'Sub folder default']);
        $both->setLocale($other)->setTitle('Sub folder other')->save($this->getPropelConnection());
        $onlyDefault = $this->factory->folder((int) $parent->getId(), ['locale' => $default, 'title' => 'Sub folder only default']);
        $none = $this->factory->folder((int) $parent->getId(), ['locale' => $default, 'title' => 'x']);
        $none->setLocale($default)->setTitle('')->save($this->getPropelConnection());
        $content = $this->factory->content($parent, ['locale' => $default, 'title' => 'Folder content default']);
        $content->setLocale($other)->setTitle('Folder content other')->save($this->getPropelConnection());
        $contentOnlyDefault = $this->factory->content($parent, ['locale' => $default, 'title' => 'Folder content only default']);

        $titles = static fn ($crawler): array => $crawler->filter('table tbody a.fw-medium')->each(static fn ($link): string => trim($link->text()));

        // The language being edited is the default one: the list still reads in the interface language.
        $crawler = $this->client->request('GET', '/admin/folders?folder_id='.$parent->getId().'&'.$lang.'&edit_language_id='.$this->defaultLang->getId());
        $rows = $titles($crawler);
        self::assertContains('Sub folder other', $rows);
        self::assertNotContains('Sub folder default', $rows);
        self::assertContains('Sub folder only default', $rows);
        self::assertContains('#'.$none->getId(), $rows);
        self::assertContains('Folder content other', $rows);
        self::assertNotContains('Folder content default', $rows);
        self::assertContains('Folder content only default', $rows);

        // Sorted by title, the folders without a title in the interface language stay listed.
        $crawler = $this->client->request('GET', '/admin/folders?folder_id='.$parent->getId().'&'.$lang.'&order=title');
        $sorted = $titles($crawler);
        self::assertContains('Sub folder other', $sorted);
        self::assertContains('Sub folder only default', $sorted);
        self::assertContains('#'.$none->getId(), $sorted);

        $crawler = $this->client->request('GET', '/admin/folders/update/'.$parent->getId().'?'.$lang.'&edit_language_id='.$this->defaultLang->getId());
        $children = $crawler->filter('#tab-children table tbody a')->each(static fn ($link): string => trim($link->text()));
        self::assertContains('Sub folder other', $children);
        self::assertNotContains('Sub folder default', $children);
        self::assertContains('Sub folder only default', $children);
        self::assertContains('#'.$none->getId(), $children);
    }

    public function testTheModuleHookListReadsInTheInterfaceLanguageWithAFallback(): void
    {
        $default = (string) $this->defaultLang->getLocale();
        $other = (string) $this->otherLang->getLocale();
        $connection = $this->getPropelConnection();
        $module = $this->factory->paymentModule('HookLanguageModule');
        $module->setLocale($default)->setTitle('Hook module default')->save($connection);
        $module->setLocale($other)->setTitle('Hook module other')->save($connection);
        $untitledModule = $this->factory->paymentModule('HookLanguageUntitled');

        $hooks = [];
        foreach ([['hook.language.both', 'Hook default', 'Hook other'], ['hook.language.default', 'Hook only default', null], ['hook.language.none', null, null]] as [$code, $defaultTitle, $otherTitle]) {
            $hook = (new Hook())->setCode($code)->setType(TemplateDefinition::BACK_OFFICE)->setNative(false)->setActivate(true)->setBlock(false)->setByModule(false);
            if (null !== $defaultTitle) {
                $hook->setLocale($default)->setTitle($defaultTitle);
            }
            if (null !== $otherTitle) {
                $hook->setLocale($other)->setTitle($otherTitle);
            }
            $hook->save($connection);
            $hooks[$code] = $hook;
            foreach ([$module, $untitledModule] as $position => $hooked) {
                (new ModuleHook())->setModuleId($hooked->getId())->setHookId($hook->getId())->setClassname('Fixture\\Hook')->setMethod('onHook')->setActive(true)->setModuleActive(true)->setHookActive(true)->setPosition($position + 1)->save($connection);
            }
        }

        $crawler = $this->client->request('GET', '/admin/module-hooks?lang='.$this->otherLang->getCode());
        $page = (string) $this->client->getResponse()->getContent();

        self::assertStringContainsString('Hook other', $page);
        self::assertStringNotContainsString('Hook default', $page);
        self::assertStringContainsString('Hook only default', $page);
        self::assertStringContainsString('Hook module other', $page);
        self::assertStringNotContainsString('Hook module default', $page);
        $titles = $crawler->filter('[data-testid="module-hook-group-'.$hooks['hook.language.none']->getId().'"] .fw-semibold')->each(static fn ($title): string => trim($title->text()));
        self::assertContains('hook.language.none', $titles, 'A hook with no title anywhere shows its code.');
        self::assertContains('HookLanguageUntitled', $titles, 'A module with no title anywhere shows its code.');
    }

    public function testTheStateListAndTheStateSheetReadTheirCountriesInTheInterfaceLanguageWithAFallback(): void
    {
        $both = $this->factory->country(['isocode' => '989', 'isoalpha2' => 'ZQ', 'isoalpha3' => 'ZQQ']);
        $both->setLocale($this->defaultLang->getLocale())->setTitle('State country default')->save($this->getPropelConnection());
        $both->setLocale($this->otherLang->getLocale())->setTitle('State country other')->save($this->getPropelConnection());
        $none = $this->factory->country(['isocode' => '988', 'isoalpha2' => 'ZP', 'isoalpha3' => 'ZPP']);
        $stateOfBoth = $this->stateOf($both, 'QA', 'State of both');
        $stateOfNone = $this->stateOf($none, 'PA', 'State of none');
        $lang = 'lang='.$this->otherLang->getCode();

        $rowOf = function (Country $country, string $state) use ($lang): string {
            $crawler = $this->client->request('GET', '/admin/configuration/states?country_id='.$country->getId().'&'.$lang);
            $rows = array_values(array_filter(
                $crawler->filter('table tbody tr')->each(static fn ($row): string => preg_replace('/\\s+/', ' ', trim($row->text()))),
                static fn (string $row): bool => str_contains($row, $state),
            ));
            self::assertNotEmpty($rows, $state.' is listed under its default title.');

            return $rows[0];
        };
        self::assertStringContainsString('State country other', $rowOf($both, 'State of both'));
        self::assertStringNotContainsString('State country default', $rowOf($both, 'State of both'));
        self::assertStringContainsString('ZP', $rowOf($none, 'State of none'), 'A country with no title anywhere shows its code.');

        // The language being edited is the default one: the country list is a lookup and follows the interface.
        $crawler = $this->client->request('GET', '/admin/configuration/states/update/'.$stateOfBoth->getId().'?'.$lang.'&edit_language_id='.$this->defaultLang->getId());
        $labels = $crawler->filter('select[name$="[country]"] option')->each(static fn ($option): string => trim($option->text()));
        self::assertContains('State country other', $labels);
        self::assertNotContains('State country default', $labels);
        self::assertContains('ZP', $labels);
    }

    public function testTheProductSheetLookupsReadInTheInterfaceLanguageWithAFallback(): void
    {
        $defaultLocale = (string) $this->defaultLang->getLocale();
        $otherLocale = (string) $this->otherLang->getLocale();
        $lang = '?lang='.$this->otherLang->getCode();
        $product = $this->factory->product($this->factory->category(), $this->factory->taxRule(), Currency::getDefaultCurrency());

        $folder = $this->factory->folder(0, ['locale' => $defaultLocale]);
        $both = $this->factory->content($folder, ['locale' => $defaultLocale, 'title' => 'Content default']);
        $both->setLocale($otherLocale)->setTitle('Content other')->save($this->getPropelConnection());
        $onlyDefault = $this->factory->content($folder, ['locale' => $defaultLocale, 'title' => 'Content only default']);
        $none = $this->factory->content($folder, ['locale' => $defaultLocale, 'title' => 'Content none']);
        $none->setLocale($defaultLocale)->setTitle('')->save($this->getPropelConnection());

        $titles = $this->lookup(\sprintf('/admin/product/%d/available-content/%d.json%s', $product->getId(), $folder->getId(), $lang));
        self::assertSame('Content other', $titles[$both->getId()]);
        self::assertSame('Content only default', $titles[$onlyDefault->getId()]);
        self::assertSame('#'.$none->getId(), $titles[$none->getId()]);

        $category = $this->factory->category();
        $first = $this->factory->product($category, $this->factory->taxRule(), Currency::getDefaultCurrency(), ['title' => 'Product default', 'locale' => $defaultLocale]);
        $first->setLocale($otherLocale)->setTitle('Product other')->save($this->getPropelConnection());
        $second = $this->factory->product($category, $this->factory->taxRule(), Currency::getDefaultCurrency(), ['title' => 'Product only default', 'locale' => $defaultLocale]);
        $third = $this->factory->product($category, $this->factory->taxRule(), Currency::getDefaultCurrency());

        $titles = $this->lookup(\sprintf('/admin/product/%d/available-accessories/%d.json%s', $product->getId(), $category->getId(), $lang));
        self::assertSame('Product other', $titles[$first->getId()]);
        self::assertSame('Product only default', $titles[$second->getId()]);
        self::assertSame($third->getRef(), $titles[$third->getId()]);

        $attribute = $this->factory->attribute();
        $withBoth = $this->factory->attributeAv($attribute, ['locale' => $defaultLocale, 'title' => 'Value default']);
        $withBoth->setLocale($otherLocale)->setTitle('Value other')->save($this->getPropelConnection());
        $withDefault = $this->factory->attributeAv($attribute, ['locale' => $defaultLocale, 'title' => 'Value only default']);
        $withNone = $this->factory->attributeAv($attribute, ['locale' => $defaultLocale, 'title' => 'Value none']);
        $withNone->setLocale($defaultLocale)->setTitle('')->save($this->getPropelConnection());

        $titles = $this->lookup(\sprintf('/admin/product/%d/attribute-values/%d.json%s', $product->getId(), $attribute->getId(), $lang));
        self::assertSame('Value other', $titles[$withBoth->getId()]);
        self::assertSame('Value only default', $titles[$withDefault->getId()]);
        self::assertSame('#'.$withNone->getId(), $titles[$withNone->getId()]);

        $this->client->request('GET', \sprintf('/admin/product/%d/add-attribute-value-to-combination/%d/%d,%d.json%s', $product->getId(), $withBoth->getId(), $withDefault->getId(), $withNone->getId(), $lang));
        $combination = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        $titles = array_column($combination['attributes'], 'title', 'id');
        self::assertSame('Value other', $titles[$withBoth->getId()]);
        self::assertSame('Value only default', $titles[$withDefault->getId()]);
        self::assertSame('#'.$withNone->getId(), $titles[$withNone->getId()]);
    }

    public function testTheProductCreationDialogListsCategoriesInTheInterfaceLanguageWithAFallback(): void
    {
        $onlyDefault = $this->categoryTitled('Category only default', null);
        $untitled = $this->categoryTitled(null, null);

        foreach (['/admin/products', '/admin/products/create-modal'] as $url) {
            $crawler = $this->client->request('GET', $url.'?lang='.$this->otherLang->getCode().'&edit_language_id='.$this->defaultLang->getId());
            $labels = $crawler->filter('select[name$="[default_category]"] option')->each(static fn ($option): string => trim($option->text()));
            self::assertContains('Category only default', $labels, $url);
            self::assertContains('#'.$untitled->getId(), $labels, $url);
        }
    }

    /**
     * @return array<int, string>
     */
    private function lookup(string $url): array
    {
        $this->client->request('GET', $url);
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), $url);

        return array_column(json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR), 'title', 'id');
    }

    private function categoryTitled(?string $defaultTitle, ?string $otherTitle): Category
    {
        $category = $this->factory->category();
        if (null !== $defaultTitle) {
            $category->setLocale($this->defaultLang->getLocale())->setTitle($defaultTitle)->save($this->getPropelConnection());
        }
        if (null !== $otherTitle) {
            $category->setLocale($this->otherLang->getLocale())->setTitle($otherTitle)->save($this->getPropelConnection());
        }

        return $category;
    }

    public function testTheCouponCountryListsReadInTheInterfaceLanguageWithAFallback(): void
    {
        $both = $this->factory->country(['isocode' => '992', 'isoalpha2' => 'ZT', 'isoalpha3' => 'ZTT']);
        $both->setLocale($this->defaultLang->getLocale())->setTitle('Coupon country default')->save($this->getPropelConnection());
        $both->setLocale($this->otherLang->getLocale())->setTitle('Coupon country other')->save($this->getPropelConnection());
        $onlyDefault = $this->factory->country(['isocode' => '991', 'isoalpha2' => 'ZS', 'isoalpha3' => 'ZSS']);
        $onlyDefault->setLocale($this->defaultLang->getLocale())->setTitle('Coupon country only default')->save($this->getPropelConnection());
        $this->factory->country(['isocode' => '990', 'isoalpha2' => 'ZR', 'isoalpha3' => 'ZRR']);
        $coupon = $this->factory->coupon();
        $lang = 'lang='.$this->otherLang->getCode();

        // The edit page reads its lists in the interface language, whichever language is being edited.
        foreach (['/admin/coupon/create?'.$lang, '/admin/coupon/update/'.$coupon->getId().'?'.$lang.'&edit_language_id='.$this->defaultLang->getId()] as $url) {
            $crawler = $this->client->request('GET', $url);
            $labels = $crawler->filter('#for-countries-only option')->each(static fn ($option): string => trim($option->text()));
            self::assertContains('Coupon country other', $labels, $url);
            self::assertNotContains('Coupon country default', $labels, $url);
            self::assertContains('Coupon country only default', $labels, $url);
            self::assertContains('ZR', $labels, $url.': a country with no title anywhere shows its code.');
        }

        foreach (['thelia.condition.match_billing_countries', 'thelia.condition.match_delivery_countries'] as $condition) {
            $crawler = $this->client->request('GET', '/admin/coupon/draw/read/conditionInputs/'.$condition.'?'.$lang);
            $labels = $crawler->filter('select[data-testid="coupon-countries-select"] option')->each(static fn ($option): string => trim($option->text()));
            self::assertContains('Coupon country other', $labels, $condition);
            self::assertNotContains('Coupon country default', $labels, $condition);
            self::assertContains('Coupon country only default', $labels, $condition);
            self::assertContains('ZR', $labels, $condition);
        }
    }

    public function testTheCouponConditionListsReadInTheInterfaceLanguageWithAFallback(): void
    {
        $default = (string) $this->defaultLang->getLocale();
        $other = (string) $this->otherLang->getLocale();
        $category = $this->factory->category();
        $category->setLocale($default)->setTitle('Condition category default')->save($this->getPropelConnection());
        $category->setLocale($other)->setTitle('Condition category other')->save($this->getPropelConnection());
        $onlyDefaultCategory = $this->factory->category();
        $onlyDefaultCategory->setLocale($default)->setTitle('Condition category only default')->save($this->getPropelConnection());
        $untitledCategory = $this->factory->category();

        $product = $this->factory->product($category, $this->factory->taxRule(), $this->factory->currency(), ['ref' => 'COND-BOTH', 'title' => 'Condition product default', 'locale' => $default]);
        $product->setLocale($other)->setTitle('Condition product other')->save($this->getPropelConnection());
        $this->factory->product($category, $this->factory->taxRule(), $this->factory->currency(), ['ref' => 'COND-DEFAULT', 'title' => 'Condition product only default', 'locale' => $default]);
        $this->factory->product($category, $this->factory->taxRule(), $this->factory->currency(), ['ref' => 'COND-NONE']);

        $lang = '?lang='.$this->otherLang->getCode();
        $options = function (string $condition, string $select) use ($lang): array {
            $crawler = $this->client->request('GET', '/admin/coupon/draw/read/conditionInputs/thelia.condition.'.$condition.$lang);

            return $crawler->filter($select.' option')->each(static fn ($option): string => trim($option->text()));
        };

        $products = $options('cart_contains_products', 'select[data-testid="coupon-products-select"]');
        self::assertContains('Condition product other', $products);
        self::assertNotContains('Condition product default', $products);
        self::assertContains('Condition product only default', $products);
        self::assertContains('COND-NONE', $products);

        $categories = $options('cart_contains_categories', 'select[name$="[value][]"]');
        self::assertContains('Condition category other', $categories);
        self::assertNotContains('Condition category default', $categories);
        self::assertContains('Condition category only default', $categories);
        self::assertContains('#'.$untitledCategory->getId(), $categories);
    }

    public function testTheCouponExclusionChoicesReadInTheInterfaceLanguageWithAFallback(): void
    {
        $default = (string) $this->defaultLang->getLocale();
        $other = (string) $this->otherLang->getLocale();
        $both = $this->factory->coupon(['code' => 'EXCL-BOTH', 'locale' => $default, 'title' => 'Exclusion default']);
        $both->setLocale($other)->setTitle('Exclusion other')->setShortDescription('')->setDescription('')->save($this->getPropelConnection());
        $this->factory->coupon(['code' => 'EXCL-DEFAULT', 'locale' => $default, 'title' => 'Exclusion only default']);
        $this->factory->coupon(['code' => 'EXCL-NONE', 'locale' => $default, 'title' => '']);
        $current = $this->factory->coupon(['code' => 'EXCL-CURRENT', 'locale' => $default, 'title' => 'Exclusion current']);
        $lang = 'lang='.$this->otherLang->getCode();

        // Whichever language is being edited, the list is a lookup and follows the interface.
        foreach (['/admin/coupon/create?'.$lang.'&edit_language_id='.$this->defaultLang->getId(), '/admin/coupon/update/'.$current->getId().'?'.$lang.'&edit_language_id='.$this->defaultLang->getId(), '/admin/coupon/update/'.$current->getId().'?'.$lang.'&edit_language_id='.$this->otherLang->getId()] as $url) {
            $crawler = $this->client->request('GET', $url);
            $labels = $crawler->filter('#coupon-excluded option')->each(static fn ($option): string => trim($option->text()));
            self::assertContains('EXCL-BOTH (Exclusion other)', $labels, $url);
            self::assertNotContains('EXCL-BOTH (Exclusion default)', $labels, $url);
            self::assertContains('EXCL-DEFAULT (Exclusion only default)', $labels, $url);
            self::assertContains('EXCL-NONE', $labels, $url.': a promotion with no title anywhere shows its code.');
        }
    }

    private function stateOf(Country $country, string $isocode, ?string $defaultTitle): State
    {
        $state = (new State())->setCountryId($country->getId())->setIsocode($isocode)->setVisible(1);
        if (null !== $defaultTitle) {
            $state->setLocale($this->defaultLang->getLocale())->setTitle($defaultTitle);
        }
        $state->save($this->getPropelConnection());

        return $state;
    }
}
