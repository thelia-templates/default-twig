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
use Thelia\Model\CatalogPriceRule;
use Thelia\Model\ConfigQuery;
use Thelia\Model\CustomerTitleI18nQuery;
use Thelia\Model\GiftWrapping;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * Each hint of a form says what the save does: a field the save refuses empty is not "optional",
 * a frozen field is not "optional" either, a price is read as a price, and a text longer than its
 * column is refused by the form.
 */
final class FormHintsTest extends WebIntegrationTestCase
{
    private AdminSessionInjector $injector;

    private FixtureFactory $factory;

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
    }

    protected function tearDown(): void
    {
        $this->injector->clear();

        parent::tearDown();
    }

    public function testThePercentageOfAPercentageRuleIsNotMarkedOptional(): void
    {
        $rule = $this->factory->catalogPriceRule(['effectType' => CatalogPriceRule::EFFECT_TYPE_PERCENTAGE, 'percentageValue' => 10]);

        $crawler = $this->client->request('GET', '/admin/catalog-price-rule/update/'.$rule->getId());

        $label = $crawler->filter('[data-bo-catalog-price-rule-form-target="percentageField"] label');
        self::assertCount(1, $label);
        self::assertCount(0, $label->filter('.bo-form-label__optional'), 'Saving without the percentage fails: it is not optional.');
        self::assertCount(1, $label->filter('.bo-form-label__required'));
    }

    public function testTheFrozenCodeOfAGiftWrappingAndOfARelationTypeIsNotMarkedOptional(): void
    {
        $wrapping = $this->giftWrapping('3.90');
        $type = $this->factory->productAssociationType('hint_type');

        $gift = $this->client->request('GET', '/admin/configuration/gift-wrapping/update/'.$wrapping->getId());
        $relation = $this->client->request('GET', '/admin/configuration/product-association-type/update/'.$type->getId());

        foreach ([$gift, $relation] as $page) {
            $label = $page->filter('label[for$="_code"]');
            self::assertCount(1, $label);
            self::assertCount(0, $label->filter('.bo-form-label__optional'), 'The code is frozen, not optional.');
            self::assertNotNull($page->filter('input[name$="[code]"]')->attr('disabled'), 'The code is frozen.');
        }
    }

    public function testThePriceOfAGiftWrappingShowsTwoDecimals(): void
    {
        $wrapping = $this->giftWrapping('3.90');

        $crawler = $this->client->request('GET', '/admin/configuration/gift-wrapping/update/'.$wrapping->getId());

        self::assertSame('3.90', $crawler->filter('input[name$="[price]"]')->attr('value'));
    }

    public function testTheHelpOfTheLegalIdentifiersDoesNotPromiseAnObligationTheSaveDoesNotApply(): void
    {
        $customer = $this->factory->customer($this->factory->customerTitle());
        $crawler = $this->client->request('GET', '/admin/customer/update?customer_id='.$customer->getId());
        self::assertSame(200, $this->client->getResponse()->getStatusCode());

        $help = $crawler->filter('label[for$="_siret"] .bo-form-label__help, label[for$="_vat_number"] .bo-form-label__help');
        self::assertCount(2, $help);
        foreach ($help as $node) {
            self::assertStringNotContainsString('Required', $node->textContent);
            self::assertStringContainsString('Checked when filled in.', $node->textContent);
        }
    }

    public function testACustomerTitleLongerThanItsColumnsIsRefusedByTheForm(): void
    {
        $crawler = $this->client->request('GET', '/admin/configuration/customer-titles');
        $form = $crawler->filter('form[action$="/customer-titles/create"]')->first()->form();
        $before = CustomerTitleI18nQuery::create()->count();

        $values = $form->getPhpValues();
        $values['thelia_customer_title_create']['short'] = 'Much too long';
        $values['thelia_customer_title_create']['long'] = 'Short enough';
        $this->client->request('POST', $form->getUri(), $values);

        self::assertSame($before, CustomerTitleI18nQuery::create()->count(), 'A short form of more than 10 characters is not saved.');
        $crawler = $this->client->followRedirect();
        $flash = $crawler->filter('[data-testid="bo-flash-danger"]');
        self::assertGreaterThan(0, $flash->count(), 'The administrator is told.');
        self::assertStringContainsString('10 characters', $flash->text(), 'The form says how long the text may be, the database does not have to.');

        $values['thelia_customer_title_create']['short'] = 'Dr';
        $values['thelia_customer_title_create']['long'] = str_repeat('x', 46);
        $this->client->request('POST', $form->getUri(), $values);
        self::assertSame($before, CustomerTitleI18nQuery::create()->count(), 'A long form of more than 45 characters is not saved.');

        $values['thelia_customer_title_create']['long'] = str_repeat('x', 45);
        $this->client->request('POST', $form->getUri(), $values);
        self::assertGreaterThan($before, CustomerTitleI18nQuery::create()->count(), 'A title that fits is saved.');
    }

    private function giftWrapping(string $price): GiftWrapping
    {
        $wrapping = new GiftWrapping();
        $wrapping->setCode('hint-'.uniqid());
        $wrapping->setPrice($price);
        $wrapping->setTaxRuleId((int) $this->factory->taxRule()->getId());
        $wrapping->setLocale('en_US')->setTitle('Hint wrapping');
        $wrapping->save($this->getPropelConnection());

        return $wrapping;
    }
}
