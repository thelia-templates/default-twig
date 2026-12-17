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
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The product template edit page only offers what a template stores: its name. A product
 * template has no title, summary, description or conclusion, so the page never asks for
 * them: a text typed there would be dropped without a word.
 */
final class TemplateEditFormTest extends WebIntegrationTestCase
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

    public function testThePageDoesNotOfferTextsThatAreNeverSaved(): void
    {
        $template = $this->factory->template();

        $crawler = $this->client->request('GET', '/admin/configuration/templates/update?template_id='.$template->getId());

        self::assertCount(1, $crawler->filter('[data-testid="template-edit-form"]'));
        self::assertCount(1, $crawler->filter('input[name="thelia_template_modification[name]"]'), 'The name is still edited.');
        foreach (['title', 'chapo', 'description', 'postscriptum'] as $field) {
            self::assertCount(0, $crawler->filter('[name="thelia_template_modification['.$field.']"]'), 'The page offers a "'.$field.'" field that nothing stores.');
        }
    }
}
