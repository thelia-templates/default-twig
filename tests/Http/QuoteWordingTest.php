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

use BackOfficeDefaultTwigBundle\Tests\Support\BuildsQuotes;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Thelia\Model\ConfigQuery;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The words of the quote screens, read in the HTML the way a merchant reads it. A quote has a
 * status, not a region, and it is a masculine word in French.
 */
final class QuoteWordingTest extends WebIntegrationTestCase
{
    use BuildsQuotes;

    private AdminSessionInjector $injector;

    private FixtureFactory $factory;

    protected function setUp(): void
    {
        parent::setUp();

        if (ConfigQuery::read('active-admin-template') !== 'default-twig') {
            self::markTestSkipped('The Twig back-office is not the active admin template of the test shop: its routes are not registered.');
        }
        foreach (['fr_FR', 'en_US'] as $locale) {
            if (LangQuery::create()->findOneByLocale($locale) === null) {
                self::markTestSkipped('The test shop lacks the language '.$locale.'.');
            }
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
            $this->getService(EventDispatcherInterface::class)->removeSubscriber($this->injector);
            $this->injector->clear();
        }

        parent::tearDown();
    }

    public function testTheListCallsTheStateOfAQuoteItsStatusInFrench(): void
    {
        $this->aRejectedQuote();

        $crawler = $this->page('/admin/quotes', 'fr_FR');

        self::assertSame('Statut', trim($crawler->filter('label[for="quote-filter-state"]')->text()));
        self::assertStringContainsString('Statut', $crawler->filter('[data-testid="datatable-quotes"] thead, table thead')->first()->text());
        self::assertStringNotContainsString('État/région', $crawler->filter('body')->text());
    }

    public function testARejectedQuoteIsRefuseInFrenchInTheListTheFilterAndTheSheet(): void
    {
        $quote = $this->aRejectedQuote();

        $list = $this->page('/admin/quotes', 'fr_FR');
        self::assertStringContainsString('Refusé', $list->filter('[data-testid="datatable-quotes-row"]')->first()->text());
        self::assertContains('Refusé', $list->filter('#quote-filter-state option')->each(static fn (Crawler $option): string => trim($option->text())));
        self::assertStringNotContainsString('Refusée', $list->filter('body')->text());

        $sheet = $this->page('/admin/quotes/'.$quote->getId(), 'fr_FR');
        self::assertSame('Refusé', trim($sheet->filter('[data-testid="quote-state"]')->text()));
    }

    public function testTheEnglishScreensReadStatusAndRejected(): void
    {
        $quote = $this->aRejectedQuote();

        $list = $this->page('/admin/quotes', 'en_US');
        self::assertSame('Status', trim($list->filter('label[for="quote-filter-state"]')->text()));
        self::assertSame('Rejected', trim($this->page('/admin/quotes/'.$quote->getId(), 'en_US')->filter('[data-testid="quote-state"]')->text()));
    }

    private function aRejectedQuote(): \Thelia\Model\Quote
    {
        $customer = $this->factory->customer($this->factory->customerTitle(), ['firstname' => 'Word', 'lastname' => 'Quote']);
        $customer->setEnable(1)->save($this->getPropelConnection());

        return $this->aQuote($customer, ['state' => 'rejected', 'total' => '100.000000']);
    }

    private function page(string $path, string $locale): Crawler
    {
        $crawler = $this->client->request('GET', $path.'?lang='.$locale);

        self::assertSame(200, $this->client->getResponse()->getStatusCode(), $path);

        return $crawler;
    }
}
