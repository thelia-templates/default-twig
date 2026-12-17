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
use Thelia\Model\LangQuery;
use Thelia\Model\ProductDocument;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The title typed on a document card is saved in the language the card is shown in.
 */
final class DocumentTitleEditLanguageTest extends WebIntegrationTestCase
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
    }

    protected function tearDown(): void
    {
        if (isset($this->injector)) {
            $this->injector->clear();
        }

        parent::tearDown();
    }

    public function testTheTitleIsSavedInTheEditLanguageAndTheDefaultOneIsKept(): void
    {
        $defaultLang = Lang::getDefaultLanguage();
        $otherLang = LangQuery::create()->filterByByDefault(0)->filterByActive(1)->orderByLocale()->findOne();
        self::assertNotNull($otherLang, 'The test shop has a single active language.');

        $product = $this->factory->product($this->factory->category(), $this->factory->taxRule(), $this->factory->currency());
        $document = (new ProductDocument())->setProductId($product->getId())->setFile('title-lang.pdf')->setVisible(1)->setPosition(1);
        $document->setLocale($defaultLang->getLocale())->setTitle('Default title');
        $document->save();

        $admin = $this->factory->admin();
        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);

        $html = (string) $this->client->request('GET', '/admin/products/update?product_id='.$product->getId())->html();
        self::assertSame(1, preg_match('/<meta name="bo-token" content="([^"]+)"/', $html, $matches), 'The page renders the back-office token.');

        $this->client->request(
            'POST',
            '/admin/document/type/product/'.$document->getId().'/update-title?edit_language_id='.$otherLang->getId(),
            ['_token' => $matches[1], 'title' => 'Titre de test'],
        );
        self::assertLessThan(400, $this->client->getResponse()->getStatusCode());

        $saved = \Thelia\Model\ProductDocumentQuery::create()->findPk($document->getId());
        self::assertNotNull($saved);
        self::assertSame('Titre de test', $saved->setLocale($otherLang->getLocale())->getTitle(), 'The title lands in the edit language.');
        self::assertSame('Default title', $saved->setLocale($defaultLang->getLocale())->getTitle(), 'The default language keeps its title.');
    }
}
