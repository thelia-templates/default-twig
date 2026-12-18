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

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Thelia\Model\Admin;
use Thelia\Model\AdminLogQuery;
use Thelia\Model\ConfigQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;

/**
 * The lost password form mails the administrator it names a link that sets a new
 * password: it is what a visitor who knows a login may ask for, a few times. Whatever
 * the visitor typed, the answer is the same: it must not tell which logins and
 * addresses belong to an administrator.
 */
final class LostPasswordTest extends WebIntegrationTestCase
{
    private const URL = '/admin/lost-password';

    private const PER_ADMIN = 5;

    private const PER_CALLER = 10;

    private const SUCCESS_URL = '/admin/password-create-request-success';

    private FixtureFactory $factory;

    protected function setUp(): void
    {
        parent::setUp();

        if (ConfigQuery::read('active-admin-template') !== 'default-twig') {
            self::markTestSkipped('The Twig back-office is not the active admin template of the test shop: its routes are not registered.');
        }

        $this->factory = new FixtureFactory($this->getPropelConnection());
        // The throttle of the caller survives the test transaction: the key AuthThrottle
        // writes for the test client, whose address is 127.0.0.1.
        $this->getService(CacheItemPoolInterface::class)->deleteItem('bo_auth_throttle.'.sha1(inet_pton('127.0.0.1').'|lost-password'));
    }

    protected function tearDown(): void
    {
        ConfigQuery::resetCache();

        parent::tearDown();
    }

    /**
     * A request that names an administrator is a request like the others: it does not
     * give the caller a fresh count of attempts to guess the next login with.
     */
    public function testAValidRequestDoesNotRenewTheCallersAttempts(): void
    {
        $admins = [];
        for ($asked = 0; $asked < self::PER_CALLER; ++$asked) {
            // Each administrator is asked for once: only the count per caller is at play.
            $admin = $this->factory->admin();
            $this->resetTheLimitOf($admin);
            $this->ask($admin->getLogin());
            self::assertSame(302, $this->client->getResponse()->getStatusCode(), \sprintf('request %d', $asked + 1));
        }

        $this->ask('nobody-by-that-name');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString('Too many attempts', (string) $this->client->getResponse()->getContent());
    }

    public function testAnAdministratorIsMailedALink(): void
    {
        $admin = $this->factory->admin();
        $this->resetTheLimitOf($admin);

        $this->ask($admin->getLogin(), withAShopAddress: true);

        $this->assertTheSameAnswer();
        self::assertSame(1, $this->mailsTo((string) $admin->getEmail()));
    }

    public function testAnUnknownLoginIsAnsweredLikeAKnownOne(): void
    {
        $before = $this->logged('Lost password request for an unknown username or email');

        $this->ask('nobody-'.bin2hex(random_bytes(4)), withAShopAddress: true);

        $this->assertTheSameAnswer();
        self::assertSame([], self::getMailerMessages(), 'Nobody is mailed.');
        self::assertSame($before + 1, $this->logged('Lost password request for an unknown username or email'));
    }

    public function testAnUnknownEmailAddressIsAnsweredLikeAKnownOne(): void
    {
        $before = $this->logged('Lost password request for an unknown username or email');

        $this->ask('nobody-'.bin2hex(random_bytes(4)).'@example.com', withAShopAddress: true);

        $this->assertTheSameAnswer();
        self::assertSame([], self::getMailerMessages(), 'Nobody is mailed.');
        self::assertSame($before + 1, $this->logged('Lost password request for an unknown username or email'));
    }

    public function testAnAdministratorWithoutAnEmailAddressIsAnsweredLikeAnyOther(): void
    {
        $admin = $this->factory->admin(['email' => '']);
        $this->resetTheLimitOf($admin);
        $before = $this->logged('Lost password request for an administrator without an email');

        $this->ask($admin->getLogin(), withAShopAddress: true);

        $this->assertTheSameAnswer();
        self::assertSame([], self::getMailerMessages(), 'There is no address to mail.');
        self::assertSame($before + 1, $this->logged('Lost password request for an administrator without an email'));
    }

    /**
     * Whoever knows a login mails that administrator a few links an hour, not a flood,
     * and the request beyond reads like any other.
     */
    public function testAnAdministratorIsMailedFiveLinksAnHourNotOneMore(): void
    {
        $admin = $this->factory->admin();
        $this->resetTheLimitOf($admin);

        for ($asked = 0; $asked < self::PER_ADMIN; ++$asked) {
            $this->ask($admin->getLogin());
            self::assertSame(302, $this->client->getResponse()->getStatusCode(), \sprintf('request %d', $asked + 1));
        }
        $before = $this->logged('Too many lost password requests for this administrator');

        $this->ask($admin->getLogin(), withAShopAddress: true);

        $this->assertTheSameAnswer();
        self::assertSame(0, $this->mailsTo((string) $admin->getEmail()), 'No link beyond the limit.');
        self::assertSame($before + 1, $this->logged('Too many lost password requests for this administrator'));
    }

    /**
     * The answer to the last request: the success page, and no error on the form.
     */
    private function assertTheSameAnswer(): void
    {
        $response = $this->client->getResponse();

        self::assertSame(302, $response->getStatusCode());
        self::assertSame(self::SUCCESS_URL, parse_url((string) $response->headers->get('Location'), \PHP_URL_PATH));
        self::assertStringNotContainsString('lost-password-error', (string) $response->getContent());
    }

    /**
     * The mails the last request sent to this address.
     */
    private function mailsTo(string $address): int
    {
        return \count(array_filter(
            self::getMailerMessages(),
            static fn (object $message): bool => $message instanceof Email && $message->getTo()[0]->getAddress() === $address,
        ));
    }

    private function logged(string $message): int
    {
        return AdminLogQuery::create()->filterByAction('ADMIN_LOST_PASSWORD')->filterByMessage($message)->count();
    }

    /**
     * @param bool $withAShopAddress whether the shop has the sender address a mail needs to leave
     */
    private function ask(string $login, bool $withAShopAddress = false): void
    {
        $crawler = $this->client->request('GET', self::URL);
        $token = (string) $crawler->filter('input[name="lost_password[_token]"]')->attr('value');

        if ($withAShopAddress) {
            // After the first request: a configuration written before it loses the session.
            ConfigQuery::write('store_email', 'shop@example.com');
            ConfigQuery::resetCache();
        }

        $this->client->request('POST', self::URL, ['lost_password' => ['username_or_email' => $login, '_token' => $token]]);
    }

    private function resetTheLimitOf(Admin $admin): void
    {
        $limiter = $this->getService('limiter.admin_lost_password');
        self::assertInstanceOf(RateLimiterFactoryInterface::class, $limiter);
        $limiter->create((string) $admin->getId())->reset();
    }
}
