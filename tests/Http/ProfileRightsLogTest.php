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

use Propel\Runtime\ActiveQuery\Criteria;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Model\AdminLogQuery;
use Thelia\Model\ConfigQuery;
use Thelia\Model\ProfileResourceQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * A change of the rights of a profile leaves a line in the administration logs, as every
 * other change of a profile does.
 */
final class ProfileRightsLogTest extends WebIntegrationTestCase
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

    public function testChangingTheResourceRightsOfAProfileIsLogged(): void
    {
        $profile = $this->factory->profile(['title' => 'Warehouse']);

        $this->client->request('POST', '/admin/configuration/profiles/saveResourceAccess', [
            '_token' => $this->token(),
            'profile_id' => (string) $profile->getId(),
            'resource' => [AdminResources::PRODUCT => [AccessManager::VIEW, AccessManager::UPDATE]],
        ]);

        self::assertTrue($this->client->getResponse()->isRedirect());
        self::assertSame(1, ProfileResourceQuery::create()->filterByProfileId($profile->getId())->count(), 'The rights were saved.');
        $line = AdminLogQuery::create()->filterByResource(AdminResources::PROFILE)->filterByResourceId($profile->getId())->filterByMessage('%resource rights%', Criteria::LIKE)->findOne();
        self::assertNotNull($line, 'The change of the rights leaves a line in the administration logs.');
        self::assertStringContainsString('Warehouse', $line->getMessage());
    }

    public function testChangingTheModuleRightsOfAProfileIsLogged(): void
    {
        $profile = $this->factory->profile(['title' => 'Warehouse']);

        $this->client->request('POST', '/admin/configuration/profiles/saveModuleAccess', [
            '_token' => $this->token(),
            'profile_id' => (string) $profile->getId(),
            'module' => [],
        ]);

        self::assertTrue($this->client->getResponse()->isRedirect());
        $line = AdminLogQuery::create()->filterByResource(AdminResources::PROFILE)->filterByResourceId($profile->getId())->filterByMessage('%module rights%', Criteria::LIKE)->findOne();
        self::assertNotNull($line, 'The change of the module rights leaves a line in the administration logs.');
    }

    private function token(): string
    {
        $html = (string) $this->client->request('GET', '/admin/brand')->html();
        self::assertSame(1, preg_match('/<meta name="bo-token" content="([^"]+)"/', $html, $matches), 'The back office renders its token.');

        return $matches[1];
    }
}
