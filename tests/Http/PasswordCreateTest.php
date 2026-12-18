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

use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Cache\CacheItemPoolInterface;
use Thelia\Core\Security\Token\TokenFingerprint;
use Thelia\Model\Admin;
use Thelia\Model\AdminQuery;
use Thelia\Model\ConfigQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tools\TokenProvider;

/**
 * The page that sets a new password opens only for the token mailed to an
 * administrator: a token of another form opens nothing.
 */
final class PasswordCreateTest extends WebIntegrationTestCase
{
    private const URL = '/admin/password-create/';

    private const NEW_PASSWORD = 'a-new-password-long-enough';

    private FixtureFactory $factory;

    protected function setUp(): void
    {
        parent::setUp();

        if (ConfigQuery::read('active-admin-template') !== 'default-twig') {
            self::markTestSkipped('The Twig back-office is not the active admin template of the test shop: its routes are not registered.');
        }

        $this->factory = new FixtureFactory($this->getPropelConnection());
        $this->getService(CacheItemPoolInterface::class)->deleteItem('bo_auth_throttle.'.sha1(inet_pton('127.0.0.1').'|create-password'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedTokens(): iterable
    {
        yield 'one space' => ['%20'];
        yield 'three spaces' => ['%20%20%20'];
        yield 'uppercase' => [strtoupper(md5('token'))];
        yield 'too short' => [substr(md5('token'), 0, 31)];
    }

    #[DataProvider('refusedTokens')]
    public function testARefusedTokenOpensNoPasswordForm(string $refusedToken): void
    {
        $this->administratorWithToken('');

        $crawler = $this->client->request('GET', self::URL.$refusedToken);

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertCount(0, $crawler->filter('input[name="create_password[password]"]'));
    }

    #[DataProvider('refusedTokens')]
    public function testARefusedTokenChangesNoPassword(string $refusedToken): void
    {
        $upgraded = $this->administratorWithToken('');
        $passwordBefore = (string) $upgraded->getPassword();

        // The form is opened in this session first, so that a CSRF token exists.
        $token = TokenProvider::generateToken();
        $this->administratorWithToken($token);
        $csrf = $this->openForm($token);

        $this->client->request('POST', self::URL.$refusedToken, ['create_password' => [
            'password' => self::NEW_PASSWORD,
            'password_confirm' => self::NEW_PASSWORD,
            '_token' => $csrf,
        ]]);

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame($passwordBefore, (string) AdminQuery::create()->findPk($upgraded->getId())?->getPassword());
    }

    public function testATokenThatDiffersFromTheStoredOneByCaseOpensNothing(): void
    {
        $token = TokenProvider::generateToken();
        $this->administratorWithToken(strtoupper($token));

        $crawler = $this->client->request('GET', self::URL.$token);

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertCount(0, $crawler->filter('input[name="create_password[password]"]'));
    }

    public function testTheMailedTokenSetsANewPassword(): void
    {
        $token = TokenProvider::generateToken();
        $admin = $this->administratorWithToken($token);

        $csrf = $this->openForm($token);
        $this->client->request('POST', self::URL.$token, ['create_password' => [
            'password' => self::NEW_PASSWORD,
            'password_confirm' => self::NEW_PASSWORD,
            '_token' => $csrf,
        ]]);

        self::assertSame(302, $this->client->getResponse()->getStatusCode());
        $reloaded = AdminQuery::create()->findPk($admin->getId());
        self::assertNotNull($reloaded);
        self::assertNull($reloaded->getPasswordRenewToken());
        self::assertTrue(password_verify(self::NEW_PASSWORD, (string) $reloaded->getPassword()));
    }

    public function testATooShortPasswordIsRefusedInTheLanguageOfThePage(): void
    {
        $token = TokenProvider::generateToken();
        $this->administratorWithToken($token);
        $csrf = $this->openForm($token);

        $this->client->request('POST', self::URL.$token.'?lang=fr', ['create_password' => [
            'password' => 'ab',
            'password_confirm' => 'ab',
            '_token' => $csrf,
        ]]);

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString(
            \sprintf('Le mot de passe doit contenir au moins %d caractères.', (int) ConfigQuery::getMinimuAdminPasswordLength()),
            (string) $this->client->getResponse()->getContent(),
        );
    }

    public function testTwoDifferentPasswordsAreRefusedInTheLanguageOfThePage(): void
    {
        $token = TokenProvider::generateToken();
        $this->administratorWithToken($token);
        $csrf = $this->openForm($token);

        $this->client->request('POST', self::URL.$token.'?lang=fr', ['create_password' => [
            'password' => self::NEW_PASSWORD,
            'password_confirm' => self::NEW_PASSWORD.'x',
            '_token' => $csrf,
        ]]);

        self::assertStringContainsString('Les deux mots de passe ne correspondent pas.', (string) $this->client->getResponse()->getContent());
    }

    /**
     * The administrator a link was mailed to: the database keeps the fingerprint of the token,
     * never the token itself.
     */
    private function administratorWithToken(string $token): Admin
    {
        $admin = $this->factory->admin();
        $admin->setPasswordRenewToken('' === $token ? '' : TokenFingerprint::of($token))->save($this->getPropelConnection());

        return $admin;
    }

    /**
     * Opens the form with the mailed token and returns its CSRF token.
     */
    private function openForm(string $token): string
    {
        $crawler = $this->client->request('GET', self::URL.$token);
        $field = $crawler->filter('input[name="create_password[_token]"]');
        self::assertCount(1, $field, 'The mailed token must open the password form.');

        return (string) $field->attr('value');
    }
}
