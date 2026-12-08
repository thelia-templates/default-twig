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
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Model\ConfigQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The screen of the translations reads and saves under one right, admin.configuration.translations:
 * the right to change the languages of the shop says nothing about its texts.
 */
final class TranslationsSaveRightTest extends WebIntegrationTestCase
{
    private const string SCREEN_URL = '/admin/configuration/translations';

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
    }

    protected function tearDown(): void
    {
        if (isset($this->injector)) {
            $this->getService(EventDispatcherInterface::class)->removeSubscriber($this->injector);
            $this->injector->clear();
        }

        parent::tearDown();
    }

    public function testAProfileThatMayUpdateTranslationsSavesWithoutTheLanguageRight(): void
    {
        $this->actAs([AdminResources::TRANSLATIONS => [AccessManager::VIEW, AccessManager::UPDATE]]);
        $token = $this->token();

        $this->client->request('POST', self::SCREEN_URL.'/update', ['_token' => $token]);

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
    }

    public function testAProfileThatMayOnlyUpdateLanguagesCannotSave(): void
    {
        $this->actAs([
            AdminResources::TRANSLATIONS => [AccessManager::VIEW],
            AdminResources::LANGUAGE => [AccessManager::VIEW, AccessManager::UPDATE],
        ]);
        $token = $this->token();

        $this->client->request('POST', self::SCREEN_URL.'/update', ['_token' => $token]);

        self::assertSame(403, $this->client->getResponse()->getStatusCode());
    }

    /**
     * @param array<string, list<string>> $grants
     */
    private function actAs(array $grants): void
    {
        $admin = $this->factory->restrictedAdmin($grants);
        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);
    }

    private function token(): string
    {
        $html = (string) $this->client->request('GET', self::SCREEN_URL)->html();
        self::assertSame(1, preg_match('/<meta name="bo-token" content="([^"]+)"/', $html, $matches), 'The page renders the back-office token.');

        return $matches[1];
    }
}
