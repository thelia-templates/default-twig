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
use Thelia\Model\Category;
use Thelia\Model\CategoryQuery;
use Thelia\Model\ConfigQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The category tree: a visible zone takes the drop for the top level, a moved category goes to
 * the end of its new parent, and a refused move says why in the language of the administrator.
 */
final class CategoryTreeMoveTest extends WebIntegrationTestCase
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

    public function testTheTreeOffersAZoneForTheTopLevelOutsideTheList(): void
    {
        $crawler = $this->client->request('GET', '/admin/categories/tree');

        $zone = $crawler->filter('[data-testid="category-tree-root-zone"]');
        self::assertCount(1, $zone, 'A visible zone takes the drop for the top level.');
        self::assertSame('root', $zone->attr('data-bo-category-tree-target'));
        self::assertSame('0', $zone->attr('data-parent-id'));
        self::assertCount(0, $crawler->filter('[data-testid="category-tree-root"] [data-testid="category-tree-root-zone"]'), 'The list of categories does not cover the zone.');
        self::assertCount(1, $crawler->filter('[data-testid="category-tree-error"][data-bo-category-tree-target="alert"]'), 'The page has a place to say why a move was refused.');
    }

    public function testAMovedCategoryGoesToTheEndOfItsNewParent(): void
    {
        $parent = $this->titled(['position' => 1]);
        $this->titled(['parent' => $parent->getId(), 'position' => 1]);
        $this->titled(['parent' => $parent->getId(), 'position' => 2]);
        $other = $this->titled(['position' => 2]);
        $moved = $this->titled(['parent' => $other->getId(), 'position' => 7]);

        $this->move($moved, (int) $parent->getId());

        self::assertSame(200, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
        $fresh = $this->fresh($moved);
        self::assertSame((int) $parent->getId(), (int) $fresh->getParent());
        self::assertSame(3, (int) $fresh->getPosition(), 'The category is last among the children of its new parent.');
    }

    public function testACategoryDroppedOnTheTopLevelGoesAfterTheLastTopLevelCategory(): void
    {
        $last = CategoryQuery::create()->filterByParent(0)->orderByPosition('desc')->findOne();
        $lastPosition = (int) $last?->getPosition();
        $parent = $this->titled();
        $moved = $this->titled(['parent' => $parent->getId(), 'position' => 1]);
        $parentPosition = (int) $this->fresh($parent)->getPosition();

        $this->move($moved, 0);

        $fresh = $this->fresh($moved);
        self::assertSame(0, (int) $fresh->getParent());
        self::assertGreaterThan(max($lastPosition, $parentPosition), (int) $fresh->getPosition(), 'No other top-level category holds its position.');
        self::assertSame(1, CategoryQuery::create()->filterByParent(0)->filterByPosition($fresh->getPosition())->count());
    }

    public function testAMoveIntoOneOfItsOwnSubcategoriesIsRefusedInWords(): void
    {
        $parent = $this->titled();
        $child = $this->titled(['parent' => $parent->getId()]);

        $this->move($parent, (int) $child->getId());

        $response = $this->client->getResponse();
        self::assertSame(400, $response->getStatusCode());
        $error = (string) (json_decode((string) $response->getContent(), true)['error'] ?? '');
        self::assertSame('A category cannot be moved into one of its own subcategories.', $error, 'The answer is a sentence for the administrator, not a code.');
        self::assertSame(0, (int) $this->fresh($parent)->getParent());
    }

    public function testTheScriptShowsTheReasonOfARefusalAndNeverSwallowsIt(): void
    {
        $script = (string) file_get_contents(__DIR__.'/../../assets/controllers/bo-category-tree_controller.js');

        self::assertStringContainsString("static targets = ['root', 'node', 'children', 'alert', 'alertText']", $script);
        self::assertStringContainsString('body.error', $script, 'The message of the server is read from its JSON answer.');
        self::assertStringContainsString('this.showAlert(await this.messageOf(response))', $script, 'A refused move is shown.');
        self::assertMatchesRegularExpression('/onDragStart\(event\) \{[^}]*event\.stopPropagation\(\);/', $script, 'The nodes are nested: the start of a drag on a sub-category must not be taken over by its parent.');
        self::assertDoesNotMatchRegularExpression('/catch \(e\) \{\s*\/\/ silent/', $script, 'A failed request is not swallowed.');
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function titled(array $overrides = []): Category
    {
        $category = $this->factory->category($overrides);
        $category->setLocale('en_US')->setTitle('Category '.$category->getId())->save($this->getPropelConnection());

        return $category;
    }

    private function move(Category $category, int $newParent): void
    {
        $crawler = $this->client->request('GET', '/admin/categories/tree');
        $token = (string) $crawler->filter('[data-controller="bo-category-tree"]')->attr('data-bo-category-tree-token-value');

        $this->client->request('POST', '/admin/categories/move', [
            '_token' => $token,
            'category_id' => (string) $category->getId(),
            'new_parent_id' => (string) $newParent,
            'position' => '0',
        ]);
    }

    private function fresh(Category $category): Category
    {
        return CategoryQuery::create()->findPk($category->getId()) ?? throw new \LogicException('The category is gone.');
    }
}
