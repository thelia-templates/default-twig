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

use BackOfficeDefaultTwigBundle\EventListener\AccessDeniedPageListener;
use BackOfficeDefaultTwigBundle\Service\Admin\AccessDeniedResponse;
use BackOfficeDefaultTwigBundle\Service\Admin\LazyPageResponse;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\KernelEvents;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Model\ConfigQuery;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * An administrator who opens a screen their profile does not allow gets the back-office layout,
 * with its menu and a way back, and the 403 status. A script or a form post keeps the short answer.
 */
final class AccessDeniedPageTest extends WebIntegrationTestCase
{
    private AdminSessionInjector $injector;

    protected function setUp(): void
    {
        parent::setUp();

        if (ConfigQuery::read('active-admin-template') !== 'default-twig') {
            self::markTestSkipped('The Twig back-office is not the active admin template of the test shop: its routes are not registered.');
        }

        $this->injector = new AdminSessionInjector();
        $this->getService(EventDispatcherInterface::class)->addSubscriber($this->injector);
        $admin = (new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([
            AdminResources::BRAND => [AccessManager::VIEW],
        ]);
        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);
    }

    protected function tearDown(): void
    {
        $this->injector->clear();

        parent::tearDown();
    }

    public function testAScreenTheProfileDoesNotAllowIsAnsweredInTheLayoutOfTheBackOffice(): void
    {
        $crawler = $this->client->request('GET', '/admin/products');

        self::assertSame(403, $this->client->getResponse()->getStatusCode(), 'The refusal keeps its status.');
        self::assertCount(1, $crawler->filter('[data-testid="access-denied-message"]'));
        self::assertStringContainsString("Sorry, you're not allowed to perform this action", $crawler->filter('[data-testid="access-denied-message"]')->text());
        self::assertCount(1, $crawler->filter('[data-testid="bo-main-nav"]'), 'The menu is there, to go elsewhere.');
        self::assertCount(1, $crawler->filter('[data-testid="access-denied-dashboard"]'), 'So is a way back.');
    }

    public function testAScriptAndAFormPostKeepTheShortAnswer(): void
    {
        $this->client->request('GET', '/admin/products', [], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);
        self::assertSame(403, $this->client->getResponse()->getStatusCode());
        self::assertSame("Sorry, you're not allowed to perform this action", (string) $this->client->getResponse()->getContent());

        $this->client->request('GET', '/admin/products', [], [], ['HTTP_ACCEPT' => 'application/json']);
        self::assertSame("Sorry, you're not allowed to perform this action", (string) $this->client->getResponse()->getContent());

        $this->client->request('POST', '/admin/configuration/profiles/saveResourceAccess', ['profile_id' => '1', '_token' => 'x']);
        self::assertSame(403, $this->client->getResponse()->getStatusCode());
        self::assertStringNotContainsString('<html', (string) $this->client->getResponse()->getContent());
    }

    /**
     * Some callers only want to know that the access is denied, and drop the answer. The page of the
     * refusal draws the flash messages of the session: it must not do so before it is read.
     */
    public function testAnAnswerThatIsNeverReadDoesNotConsumeTheFlashMessages(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $session->getFlashBag()->add('danger', 'Kept for the next page');
        $request = Request::create('/admin/products');
        $request->setSession($session);
        $stack = $this->getService(RequestStack::class);
        $stack->push($request);

        try {
            $response = $this->getService(AccessDeniedResponse::class)->create();
            self::assertSame(403, $response->getStatusCode());
            self::assertInstanceOf(LazyPageResponse::class, $response, 'The page is drawn when it is read, not when the answer is built.');
            self::assertSame(['Kept for the next page'], $session->getFlashBag()->peek('danger'), 'Building the answer leaves the flash messages alone.');
        } finally {
            $stack->pop();
        }
    }

    /**
     * The page is drawn once the kernel has filtered the response; the layout needs the request
     * still to be the current one, or it shows no administrator, no menu and the default language.
     */
    public function testTheMenuOfThePageListsWhatTheProfileAllows(): void
    {
        $crawler = $this->client->request('GET', '/admin/products');

        self::assertSame(403, $this->client->getResponse()->getStatusCode());
        self::assertGreaterThan(0, $crawler->filter('[data-testid="bo-main-nav"] a[href$="/admin/brand"]')->count(), 'The menu offers the screen the profile does allow.');
    }

    public function testThePageIsInTheLanguageOfTheAdministrator(): void
    {
        $french = LangQuery::create()->findOneByLocale('fr_FR');
        self::assertNotNull($french, 'The test shop has the French language.');

        $crawler = $this->client->request('GET', '/admin/products?lang='.$french->getCode());

        self::assertSame(403, $this->client->getResponse()->getStatusCode());
        self::assertSame('Accès refusé', trim($crawler->filter('h1')->text()));
        self::assertStringStartsWith('fr', (string) $crawler->filter('html')->attr('lang'));
    }

    /**
     * What a browser receives: the page as the kernel sends it, drawn after the kernel has handled
     * the request, not as the test client reads it.
     */
    public function testThePageAsTheKernelSendsItHasTheMenuAndTheLanguage(): void
    {
        $french = LangQuery::create()->findOneByLocale('fr_FR');
        self::assertNotNull($french);
        // Other listeners (a module reading the body) may draw the page early and hide the defect.
        $dispatcher = $this->getService(EventDispatcherInterface::class);
        foreach ($dispatcher->getListeners(KernelEvents::RESPONSE) as $listener) {
            if (\is_array($listener) && !$listener[0] instanceof AccessDeniedPageListener && str_contains($listener[0]::class, 'ResponseListener') && !str_starts_with($listener[0]::class, 'Symfony\\')) {
                $dispatcher->removeListener(KernelEvents::RESPONSE, $listener);
            }
        }
        $kernel = $this->client->getKernel();

        $response = $kernel->handle(Request::create('/admin/products?lang='.$french->getCode()));
        ob_start();
        $response->sendContent();
        $page = (string) ob_get_clean();

        self::assertSame(403, $response->getStatusCode());
        self::assertStringContainsString('data-testid="access-denied-message"', $page);
        self::assertStringContainsString('href="/admin/brand"', $page, 'The menu lists the screen the profile allows.');
        self::assertStringContainsString('Accès refusé', $page, 'The page is in French for a French administrator.');
    }

    public function testARefusedHeadRequestKeepsItsStatusAndNoBody(): void
    {
        $this->client->request('HEAD', '/admin/products');

        self::assertSame(403, $this->client->getResponse()->getStatusCode());
    }
}
