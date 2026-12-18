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
use Thelia\Model\ConfigQuery;
use Thelia\Model\Template;
use Thelia\Model\TemplateQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * Deleting a product template: the core keeps a template that products still use, and the
 * screen says so instead of reloading as if the deletion had worked.
 */
final class TemplateDeletionTest extends WebIntegrationTestCase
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

    public function testATemplateUsedByAProductIsKeptAndTheScreenSaysWhy(): void
    {
        $template = $this->factory->template();
        $this->useBy($template, 2);

        $this->client->request('POST', '/admin/configuration/templates/delete', [
            '_token' => $this->token(),
            'template_id' => (string) $template->getId(),
        ]);
        self::assertTrue($this->client->getResponse()->isRedirect());
        $crawler = $this->client->followRedirect();

        self::assertNotNull(TemplateQuery::create()->findPk($template->getId()), 'The template is still there.');
        $flash = $crawler->filter('[data-testid="bo-flash-danger"]');
        self::assertCount(1, $flash, 'The administrator is told that nothing was deleted.');
        self::assertStringContainsString('2', $flash->text(), 'The message gives the number of products that use the template.');
        self::assertStringContainsString('not deleted', $flash->text());
    }

    public function testATemplateNoProductUsesIsStillDeleted(): void
    {
        $template = $this->factory->template();

        $this->client->request('POST', '/admin/configuration/templates/delete', [
            '_token' => $this->token(),
            'template_id' => (string) $template->getId(),
        ]);
        $crawler = $this->client->followRedirect();

        self::assertNull(TemplateQuery::create()->findPk($template->getId()));
        self::assertCount(0, $crawler->filter('[data-testid="bo-flash-danger"]'));
    }

    private function useBy(Template $template, int $products): void
    {
        $category = $this->factory->category();
        $taxRule = $this->factory->taxRule();
        $currency = $this->factory->currency();
        for ($i = 0; $i < $products; ++$i) {
            $product = $this->factory->product($category, $taxRule, $currency);
            $product->setTemplateId($template->getId())->save($this->getPropelConnection());
        }
    }

    private function token(): string
    {
        $crawler = $this->client->request('GET', '/admin/configuration/templates');

        return (string) $crawler->filter('#template-delete-modal input[name="_token"]')->attr('value');
    }
}
