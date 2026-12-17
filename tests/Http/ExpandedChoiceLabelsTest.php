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

use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Thelia\Model\ConfigQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * A list of ticks built from an expanded multiple choice names each tick: the back-office
 * form theme draws the label of a choice next to its box.
 */
final class ExpandedChoiceLabelsTest extends WebIntegrationTestCase
{
    private AdminSessionInjector $injector;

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
        $admin = (new FixtureFactory($this->getPropelConnection()))->admin();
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

    public function testTheVideoPlatformsOfTheStoreFormAreNamed(): void
    {
        $crawler = $this->client->request('GET', '/admin/configuration/store');

        self::assertResponseStatusCodeSame(200);
        $ticks = $crawler->filter('[data-testid="config-store-video-providers"] input[type="checkbox"]');
        self::assertCount(3, $ticks);

        $names = $crawler->filter('[data-testid="config-store-video-providers"] label.form-check-label')->each(
            static fn ($label): string => trim($label->text()),
        );
        self::assertSame(['YouTube', 'Vimeo', 'Dailymotion'], $names);

        $ticks->each(static function (Crawler $tick) use ($crawler): void {
            self::assertCount(1, $crawler->filter('label[for="'.$tick->attr('id').'"]'), 'Each tick has a label bound to it.');
        });
    }
}
