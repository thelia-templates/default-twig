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
use Thelia\Model\Lang;
use Thelia\Model\ProductDocument;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The images and documents tabs of a product: the help under the upload field matches
 * what the list allows, and every card carries a "Hidden" badge the toggle can show.
 */
final class FileTabCardsTest extends WebIntegrationTestCase
{
    private AdminSessionInjector $injector;

    private FixtureFactory $factory;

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
    }

    protected function tearDown(): void
    {
        if (isset($this->injector)) {
            $this->injector->clear();
        }

        parent::tearDown();
    }

    public function testTheDragHelpIsShownForImagesOnly(): void
    {
        $product = $this->factory->product($this->factory->category(), $this->factory->taxRule(), $this->factory->currency());

        $image = (string) $this->client->request('GET', '/admin/image/type/product/'.$product->getId().'/form-ajax')->html();
        $document = (string) $this->client->request('GET', '/admin/document/type/product/'.$product->getId().'/form-ajax')->html();

        self::assertStringContainsString('drag it where it belongs', $image);
        self::assertStringContainsString('Added at the end of the list', $document);
        self::assertStringNotContainsString('drag', $document, 'Document cards cannot be dragged.');
    }

    public function testEveryCardHoldsAHiddenBadgeShownOnlyWhileTheFileIsHidden(): void
    {
        $product = $this->factory->product($this->factory->category(), $this->factory->taxRule(), $this->factory->currency());
        $locale = Lang::getDefaultLanguage()->getLocale();
        $shown = $this->document($product->getId(), 1, $locale);
        $hidden = $this->document($product->getId(), 0, $locale);

        $crawler = $this->client->request('GET', '/admin/document/type/product/'.$product->getId().'/list-ajax');
        self::assertResponseStatusCodeSame(200);

        $badges = $crawler->filter('[data-hidden-badge]');
        self::assertCount(2, $badges, 'The badge is always in the card, so the toggle can show it.');
        self::assertSame(1, $badges->reduce(static fn ($badge): bool => !str_contains((string) $badge->attr('class'), 'd-none'))->count(), 'Only the hidden file shows it.');
        self::assertNotSame($shown->getId(), $hidden->getId());
    }

    private function document(int $productId, int $visible, string $locale): ProductDocument
    {
        $document = (new ProductDocument())->setProductId($productId)->setFile('card-'.$visible.'.pdf')->setVisible($visible)->setPosition($visible + 1);
        $document->setLocale($locale)->setTitle('Card '.$visible);
        $document->save();

        return $document;
    }
}
