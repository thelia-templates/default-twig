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
use Thelia\Model\Export;
use Thelia\Model\ExportQuery;
use Thelia\Model\Import;
use Thelia\Model\ImportQuery;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The export and import screens speak the language of the interface, whatever language the
 * administrator edits in, and the default language of the shop when the export has no title in it.
 */
final class DataTransferEditLanguageTest extends WebIntegrationTestCase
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

        $admin = $this->factory->admin();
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

    public function testTheExportListAndFormAreShownInTheLanguageOfTheInterface(): void
    {
        [$export, $translated, $default] = $this->exportTitles();
        $lang = $this->langOf('fr_FR');

        $list = (string) $this->client->request('GET', '/admin/export?lang='.$lang->getCode().'&edit_language_id='.Lang::getDefaultLanguage()->getId())->html();
        self::assertStringContainsString($translated, $list);
        self::assertStringNotContainsString($default, $list);

        $form = (string) $this->client->request('GET', '/admin/export/'.$export->getId().'?lang='.$lang->getCode().'&edit_language_id='.Lang::getDefaultLanguage()->getId())->html();
        self::assertStringContainsString($translated, $form);
        self::assertStringNotContainsString($default, $form);
    }

    public function testTheImportListAndFormAreShownInTheLanguageOfTheInterface(): void
    {
        $import = ImportQuery::create()->findOneByRef('thelia.import.price');
        self::assertInstanceOf(Import::class, $import);
        $translated = $import->setLocale('fr_FR')->getTitle();
        $default = $import->setLocale(Lang::getDefaultLanguage()->getLocale())->getTitle();
        self::assertNotSame($translated, $default);
        $lang = $this->langOf('fr_FR');

        $list = (string) $this->client->request('GET', '/admin/import?lang='.$lang->getCode().'&edit_language_id='.Lang::getDefaultLanguage()->getId())->html();
        self::assertStringContainsString((string) $translated, $list);
        self::assertStringNotContainsString((string) $default, $list);

        $form = (string) $this->client->request('GET', '/admin/import/'.$import->getId().'?lang='.$lang->getCode().'&edit_language_id='.Lang::getDefaultLanguage()->getId())->html();
        self::assertStringContainsString((string) $translated, $form);
        self::assertStringNotContainsString((string) $default, $form);
    }

    public function testAnInterfaceLanguageWithoutTitleFallsBackToTheDefaultOne(): void
    {
        [$export, , $default] = $this->exportTitles();
        $lang = $this->langOf('es_ES');

        $list = (string) $this->client->request('GET', '/admin/export?lang='.$lang->getCode().'&edit_language_id='.Lang::getDefaultLanguage()->getId())->html();
        self::assertStringContainsString($default, $list);

        $form = (string) $this->client->request('GET', '/admin/export/'.$export->getId().'?lang='.$lang->getCode().'&edit_language_id='.Lang::getDefaultLanguage()->getId())->html();
        self::assertStringContainsString($default, $form);
    }

    /**
     * @return array{Export, string, string} an export, its French title, its default-language title
     */
    private function exportTitles(): array
    {
        $export = ExportQuery::create()->findOneByRef('thelia.export.prices');
        self::assertInstanceOf(Export::class, $export);
        $translated = (string) $export->setLocale('fr_FR')->getTitle();
        $default = (string) $export->setLocale(Lang::getDefaultLanguage()->getLocale())->getTitle();
        self::assertNotSame($translated, $default, 'The demo export carries a French title.');
        self::assertSame('', (string) $export->setLocale('es_ES')->getTitle(), 'No Spanish title: the fallback case.');

        return [$export, $translated, $default];
    }

    private function langOf(string $locale): Lang
    {
        $lang = LangQuery::create()->findOneByLocale($locale);
        self::assertNotNull($lang, $locale.' is not an active language of the test shop.');

        return $lang;
    }
}
