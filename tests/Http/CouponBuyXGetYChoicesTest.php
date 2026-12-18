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
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The product list of the Buy X get Y coupon never shows an empty option.
 */
final class CouponBuyXGetYChoicesTest extends WebIntegrationTestCase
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

    public function testTheProductAndCategoryListsReadInTheLanguageOfTheInterfaceWithAFallback(): void
    {
        $category = $this->factory->category();
        $category->setLocale($this->defaultLang->getLocale())->setTitle('Default coupon category')->save($this->getPropelConnection());
        $category->setLocale($this->otherLang->getLocale())->setTitle('Other coupon category')->save($this->getPropelConnection());
        $defaultOnlyCategory = $this->factory->category();
        $defaultOnlyCategory->setLocale($this->defaultLang->getLocale())->setTitle('Default only coupon category')->save($this->getPropelConnection());

        $translated = $this->factory->product($category, $this->factory->taxRule(), $this->factory->currency(), ['ref' => 'COUPON-BOTH', 'title' => 'Default coupon product', 'locale' => $this->defaultLang->getLocale()]);
        $translated->setLocale($this->otherLang->getLocale())->setTitle('Other coupon product')->save($this->getPropelConnection());
        $this->factory->product($category, $this->factory->taxRule(), $this->factory->currency(), ['ref' => 'COUPON-DEFAULT', 'title' => 'Default only coupon product', 'locale' => $this->defaultLang->getLocale()]);

        $this->client->request('GET', '/admin/coupon/draw/inputs/thelia.coupon.type.buy_x_get_y?lang='.$this->otherLang->getCode());
        $products = (string) json_decode((string) $this->client->getResponse()->getContent(), true)[0];
        self::assertStringContainsString('Other coupon product', $products);
        self::assertStringNotContainsString('Default coupon product', $products);
        self::assertStringContainsString('Default only coupon product', $products, 'The shop language stands in for a missing title.');

        $this->client->request('GET', '/admin/coupon/draw/inputs/thelia.coupon.type.remove_amount_on_categories?lang='.$this->otherLang->getCode());
        $categories = (string) json_decode((string) $this->client->getResponse()->getContent(), true)[0];
        self::assertStringContainsString('Other coupon category', $categories);
        self::assertStringNotContainsString('Default coupon category', $categories);
        self::assertStringContainsString('Default only coupon category', $categories);
    }

    public function testTheBuyXGetYProductListFallsBackToTheReferenceForAProductWithoutATitle(): void
    {
        $product = $this->factory->product(
            $this->factory->category(),
            $this->factory->taxRule(),
            $this->factory->currency(),
            ['ref' => 'NO-DEFAULT-TITLE', 'title' => 'Titre seulement ici', 'locale' => $this->otherLang->getLocale()],
        );

        $this->client->request('GET', '/admin/coupon/draw/inputs/thelia.coupon.type.buy_x_get_y');
        $html = (string) json_decode((string) $this->client->getResponse()->getContent(), true)[0];

        self::assertMatchesRegularExpression('#<option value="'.$product->getId().'"[^>]*>\s*NO-DEFAULT-TITLE\s*</option>#', $html);
    }
}
