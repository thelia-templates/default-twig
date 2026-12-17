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
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The windows that create a folder and a content carry their parent folder silently, as
 * the one that creates a category does: no bare numeric field.
 */
final class FolderCreationWindowTest extends WebIntegrationTestCase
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

    public function testTheParentFolderIsCarriedByAHiddenField(): void
    {
        $parent = $this->factory->folder();
        $admin = $this->factory->admin();
        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);

        $crawler = $this->client->request('GET', '/admin/folders?folder_id='.$parent->getId());

        self::assertResponseStatusCodeSame(200);
        foreach (['thelia_folder_creation[parent]', 'thelia_content_creation[default_folder]'] as $name) {
            $field = $crawler->filter('input[name="'.$name.'"]');
            self::assertCount(1, $field, $name);
            self::assertSame('hidden', $field->attr('type'), $name.' is not shown to the administrator.');
            self::assertSame((string) $parent->getId(), $field->attr('value'), $name.' carries the folder being listed.');
        }
    }
}
