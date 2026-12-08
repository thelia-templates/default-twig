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
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The favicon saved under Configuration › Store, in the head of the back-office pages (thelia/thelia#4348).
 */
final class StoreFaviconTest extends WebIntegrationTestCase
{
    private const ICON_LINK = 'head link[rel="icon"]';

    private AdminSessionInjector $injector;

    private string $previousFavicon = '';

    /** @var list<string> */
    private array $files = [];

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

        $this->previousFavicon = (string) ConfigQuery::read('favicon_file', '');
        ConfigQuery::write('favicon_file', '', false);
    }

    protected function tearDown(): void
    {
        if (isset($this->injector)) {
            $this->injector->clear();
            ConfigQuery::write('favicon_file', $this->previousFavicon, false);
        }

        foreach ($this->files as $file) {
            @unlink($file);
        }

        ConfigQuery::resetCache();
        parent::tearDown();
    }

    public function testTheHeadOfAnAdminPageLinksAPngStoreFavicon(): void
    {
        $this->storeFavicon('favicon.png', $this->png());
        $this->logIn();

        $crawler = $this->client->request('GET', '/admin/configuration/store');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        $link = $crawler->filter(self::ICON_LINK);
        self::assertCount(1, $link, 'One icon, the store one.');
        self::assertSame('image/png', $link->attr('type'));
        self::assertStringStartsWith('/admin/store-media/icon', (string) $link->attr('href'));
    }

    public function testTheHeadOfAnAdminPageLinksAnSvgStoreFaviconWithItsType(): void
    {
        $this->storeFavicon('favicon.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"><rect width="1" height="1"/></svg>');
        $this->logIn();

        $crawler = $this->client->request('GET', '/admin/configuration/store');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame('image/svg+xml', $crawler->filter(self::ICON_LINK)->attr('type'));
    }

    public function testAnIcoStoreFaviconIsLinkedAsAnIcon(): void
    {
        $this->storeFavicon('favicon.ico', $this->png());
        $this->logIn();

        $crawler = $this->client->request('GET', '/admin/configuration/store');

        self::assertSame('image/x-icon', $crawler->filter(self::ICON_LINK)->attr('type'));
    }

    public function testTheLoginPageLinksTheStoreFaviconToo(): void
    {
        $this->storeFavicon('favicon.png', $this->png());

        $crawler = $this->client->request('GET', '/admin/login');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame('image/png', $crawler->filter(self::ICON_LINK)->attr('type'));
    }

    public function testWithoutAStoreFaviconTheHeadKeepsTheBrowserDefault(): void
    {
        $this->logIn();

        $crawler = $this->client->request('GET', '/admin/configuration/store');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertCount(0, $crawler->filter(self::ICON_LINK), 'No store icon: the browser asks for /favicon.ico, as before.');
    }

    public function testAStoreFaviconMissingOnDiskIsNotLinked(): void
    {
        ConfigQuery::write('favicon_file', uniqid().'-gone.png', false);
        $this->logIn();

        $crawler = $this->client->request('GET', '/admin/configuration/store');

        self::assertCount(0, $crawler->filter(self::ICON_LINK));
    }

    public function testTheIconIsServedToAVisitorWhoIsNotLoggedIn(): void
    {
        $png = $this->png();
        $this->storeFavicon('favicon.png', $png);

        $this->client->request('GET', '/admin/store-media/icon');
        $response = $this->client->getResponse();

        self::assertSame(200, $response->getStatusCode(), 'The login page shows it: the storefront publishes the same file.');
        self::assertSame('image/png', $response->headers->get('Content-Type'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function testAnSvgIconIsServedAsAnInertImage(): void
    {
        $this->storeFavicon('favicon.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><rect width="1" height="1"/></svg>');

        $this->client->request('GET', '/admin/store-media/icon');
        $response = $this->client->getResponse();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('image/svg+xml', $response->headers->get('Content-Type'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertSame("default-src 'none'; style-src 'unsafe-inline'; sandbox", $response->headers->get('Content-Security-Policy'));
    }

    public function testTheIconAnswersNotFoundWithoutAStoreFavicon(): void
    {
        $this->client->request('GET', '/admin/store-media/icon');

        self::assertSame(404, $this->client->getResponse()->getStatusCode());
    }

    private function logIn(): void
    {
        $admin = (new FixtureFactory($this->getPropelConnection()))->admin();
        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);
    }

    private function storeFavicon(string $name, string $content): void
    {
        $fileName = uniqid().'-'.$name;
        $path = $this->storeDirectory().\DIRECTORY_SEPARATOR.$fileName;
        file_put_contents($path, $content);
        $this->files[] = $path;

        ConfigQuery::write('favicon_file', $fileName, false);
    }

    private function png(): string
    {
        ob_start();
        imagepng(imagecreatetruecolor(2, 2));

        return (string) ob_get_clean();
    }

    private function storeDirectory(): string
    {
        $configured = ConfigQuery::read('images_library_path');
        $base = \is_string($configured) && $configured !== ''
            ? THELIA_ROOT.$configured
            : THELIA_LOCAL_DIR.'media'.\DIRECTORY_SEPARATOR.'images';

        $directory = $base.\DIRECTORY_SEPARATOR.'store';
        if (!is_dir($directory)) {
            mkdir($directory, 0o777, true);
        }

        return $directory;
    }
}
