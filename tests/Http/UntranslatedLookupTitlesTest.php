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
use Thelia\Model\AddressQuery;
use Thelia\Model\ConfigQuery;
use Thelia\Model\Country;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Model\State;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The countries and states of a customer or an address are read in the language of the interface,
 * and many of them have no title in it: they must still be listed, each under a label of its own,
 * or a state cannot be saved and a country cannot be picked.
 */
final class UntranslatedLookupTitlesTest extends WebIntegrationTestCase
{
    private AdminSessionInjector $injector;

    private FixtureFactory $factory;

    private Lang $defaultLang;

    private Lang $otherLang;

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

        $this->defaultLang = Lang::getDefaultLanguage();
        $other = LangQuery::create()->filterByByDefault(0)->filterByActive(1)->orderByLocale()->findOne();
        self::assertNotNull($other, 'The test shop has a single active language.');
        $this->otherLang = $other;
    }

    protected function tearDown(): void
    {
        if (isset($this->injector)) {
            $this->getService(EventDispatcherInterface::class)->removeSubscriber($this->injector);
            $this->injector->clear();
        }

        parent::tearDown();
    }

    public function testACountryWithoutATitleInTheInterfaceLanguageIsStillListed(): void
    {
        $country = $this->factory->country(['isocode' => '997', 'isoalpha2' => 'ZY', 'isoalpha3' => 'ZYY']);
        $country->setLocale($this->defaultLang->getLocale())->setTitle('Only in the default language')->save($this->getPropelConnection());
        $address = $this->factory->address($this->factory->customer($this->factory->customerTitle()), $country);

        $crawler = $this->client->request('GET', '/admin/address/update?address_id='.$address->getId().'&lang='.$this->otherLang->getCode());

        $labels = $crawler->filter('select[name$="[country]"] option')->each(static fn ($option): string => trim($option->text()));
        self::assertContains('Only in the default language', $labels);
    }

    public function testAnAddressWithAStateThatHasNoTitleInTheInterfaceLanguageCanBeSaved(): void
    {
        $country = $this->factory->country(['isocode' => '998', 'isoalpha2' => 'ZZ', 'isoalpha3' => 'ZZZ']);
        $country->setLocale($this->defaultLang->getLocale())->setTitle('Zedland')->save($this->getPropelConnection());
        $this->stateOf($country, 'ZA', 'State only in the default language');
        $withoutTitleB = $this->stateOf($country, 'ZB', null);
        $address = $this->factory->address($this->factory->customer($this->factory->customerTitle()), $country);

        $crawler = $this->client->request('GET', '/admin/address/update?address_id='.$address->getId().'&lang='.$this->otherLang->getCode());
        $labels = $crawler->filter('select[name$="[state]"] option')->each(static fn ($option): string => trim($option->text()));
        self::assertContains('State only in the default language', $labels);
        self::assertContains('ZB', $labels, 'A state with no title anywhere shows its code.');

        // Setting a value no option carries makes the crawler refuse the form.
        $form = $crawler->filter('form[name="thelia_address_update"]')->form();
        $form['thelia_address_update[state]'] = (string) $withoutTitleB->getId();
        $this->client->submit($form);

        self::assertSame($withoutTitleB->getId(), AddressQuery::create()->findPk($address->getId())?->getStateId());
    }

    private function stateOf(Country $country, string $isocode, ?string $defaultTitle): State
    {
        $state = (new State())->setCountryId($country->getId())->setIsocode($isocode)->setVisible(1);
        if (null !== $defaultTitle) {
            $state->setLocale($this->defaultLang->getLocale())->setTitle($defaultTitle);
        }
        $state->save($this->getPropelConnection());

        return $state;
    }
}
