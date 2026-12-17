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
use Thelia\Model\Category;
use Thelia\Model\ConfigQuery;
use Thelia\Model\Product;
use Thelia\Model\ProductCategoryQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The bulk "remove from additional categories" action: a product never loses its default
 * category to it, and the screen says which links it left alone.
 */
final class ProductBulkCategoryRemovalTest extends WebIntegrationTestCase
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

    public function testTheDefaultCategoryOfAProductIsLeftAloneAndReported(): void
    {
        [$product, $default, $extra] = $this->productWithTwoCategories();

        $crawler = $this->removeFromCategories($product, [$default, $extra]);

        self::assertNotNull($this->link($product, $default), 'The default category link is still there.');
        self::assertSame(1, (int) $this->link($product, $default)?->getDefaultCategory(), 'It is still the default category.');
        self::assertNull($this->link($product, $extra), 'The additional category is removed as asked.');
        self::assertStringContainsString('default category were kept', $crawler->filter('[data-testid="bo-flash-success"]')->text());
    }

    public function testAnAdditionalCategoryIsStillRemoved(): void
    {
        [$product, , $extra] = $this->productWithTwoCategories();

        $crawler = $this->removeFromCategories($product, [$extra]);

        self::assertNull($this->link($product, $extra));
        self::assertStringNotContainsString('were kept', $crawler->filter('[data-testid="bo-flash-success"]')->text());
    }

    /**
     * @return array{0: Product, 1: Category, 2: Category}
     */
    private function productWithTwoCategories(): array
    {
        $default = $this->factory->category();
        $extra = $this->factory->category();
        $product = $this->factory->product($default, $this->factory->taxRule(), $this->factory->currency());
        $this->factory->productCategory($product, $extra);

        return [$product, $default, $extra];
    }

    /**
     * @param list<Category> $categories
     */
    private function removeFromCategories(Product $product, array $categories): \Symfony\Component\DomCrawler\Crawler
    {
        $crawler = $this->client->request('GET', '/admin/products');
        $token = $crawler->filter('input[name="_token"]');
        self::assertGreaterThan(0, $token->count(), 'The product list carries a token for the bulk actions.');

        $this->client->request('POST', '/admin/products/bulk/edit', [
            '_token' => (string) $token->first()->attr('value'),
            'product_ids' => [(string) $product->getId()],
            'category_remove_ids' => array_map(static fn (Category $category): string => (string) $category->getId(), $categories),
        ], [], ['HTTP_REFERER' => '/admin/products']);
        self::assertTrue($this->client->getResponse()->isRedirect());

        return $this->client->followRedirect();
    }

    private function link(Product $product, Category $category): ?\Thelia\Model\ProductCategory
    {
        return ProductCategoryQuery::create()
            ->filterByProductId($product->getId())
            ->filterByCategoryId($category->getId())
            ->findOne();
    }
}
