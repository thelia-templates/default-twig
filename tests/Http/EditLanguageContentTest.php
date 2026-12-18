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
use Thelia\Model\Config;
use Thelia\Model\ConfigQuery;
use Thelia\Model\FeatureProductQuery;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * What the administrator writes is content: it is read and saved in the language being edited,
 * while the labels around it read in the language of the interface.
 */
final class EditLanguageContentTest extends WebIntegrationTestCase
{
    private AdminSessionInjector $injector;

    private FixtureFactory $factory;

    private Lang $defaultLang;

    private Lang $otherLang;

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

    public function testTheAttributesTabReadsItsLabelsInTheInterfaceLanguageAndItsFreeTextInTheEditLanguage(): void
    {
        [$product, $feature] = $this->productWithAFreeTextFeature();

        $this->client->request('GET', '/admin/products/attributes/tab?product_id='.$product->getId().'&lang='.$this->otherLang->getCode().'&edit_language_id='.$this->defaultLang->getId());
        $page = (string) $this->client->getResponse()->getContent();

        self::assertStringContainsString('Other template name', $page, 'The template list.');
        self::assertStringContainsString('Other attribute title', $page, 'The attributes.');
        self::assertStringContainsString('Other feature title', $page, 'The features.');
        self::assertStringNotContainsString('Default feature title', $page);
        // The value of the product is content: it follows the language being edited.
        self::assertStringContainsString('value="Default free text"', $page);
        self::assertStringNotContainsString('Other free text', $page);

        $this->client->request('GET', '/admin/products/attributes/tab?product_id='.$product->getId().'&lang='.$this->defaultLang->getCode().'&edit_language_id='.$this->otherLang->getId());
        self::assertStringContainsString('value="Other free text"', (string) $this->client->getResponse()->getContent());
    }

    public function testAFreeTextFeatureValueIsSavedInTheEditLanguage(): void
    {
        [$product, $feature] = $this->productWithAFreeTextFeature();

        // The form is opened first, so that the token of the session exists.
        $crawler = $this->client->request('GET', '/admin/products/attributes/tab?product_id='.$product->getId().'&lang='.$this->defaultLang->getCode().'&edit_language_id='.$this->otherLang->getId());
        $token = (string) $crawler->filter('form[data-testid="product-feature-batch-form"] input[name="_token"]')->attr('value');

        $this->client->request('POST', '/admin/product/'.$product->getId().'/update-attributes-and-features?lang='.$this->defaultLang->getCode().'&edit_language_id='.$this->otherLang->getId(), [
            '_token' => $token,
            'feature_text_value' => [$feature->getId() => 'Written in the edit language'],
        ]);

        $featureAv = FeatureProductQuery::create()->filterByProductId($product->getId())->filterByIsFreeText(1)->findOne()?->getFeatureAv();
        self::assertNotNull($featureAv);
        self::assertSame('Written in the edit language', $featureAv->setLocale($this->otherLang->getLocale())->getTitle());
        self::assertSame('Default free text', $featureAv->setLocale($this->defaultLang->getLocale())->getTitle(), 'The default language keeps its own value.');
    }

    public function testTheSystemVariablesEditTheWordingInTheEditLanguage(): void
    {
        $variable = (new Config())->setName('i18n_rule_variable')->setValue('1')->setHidden(0)->setSecured(0);
        $variable->setLocale($this->defaultLang->getLocale())->setTitle('Default variable title');
        $variable->save($this->getPropelConnection());
        $variable->setLocale($this->otherLang->getLocale())->setTitle('Other variable title')->save($this->getPropelConnection());

        $crawler = $this->client->request('GET', '/admin/configuration/variables?lang='.$this->defaultLang->getCode().'&edit_language_id='.$this->otherLang->getId());
        $form = 'thelia_config_update_'.$variable->getId();

        self::assertSame($this->otherLang->getLocale(), $crawler->filter('input[name="'.$form.'[locale]"]')->attr('value'), 'The dialog saves in the language being edited.');
        self::assertSame('Other variable title', $crawler->filter('input[name="'.$form.'[title]"]')->attr('value'), 'The dialog shows the wording of that language.');
        self::assertSame($this->otherLang->getLocale(), $crawler->filter('input[name="thelia_config_create[locale]"]')->attr('value'), 'A new variable is written in the language being edited.');
        self::assertGreaterThan(0, \count($crawler->filter('[data-testid="variables-edit-language"] a[href*="edit_language_id="], [data-testid="variables-edit-language"] option')), 'The page offers the language being edited.');
        self::assertStringContainsString('Default variable title', (string) $this->client->getResponse()->getContent(), 'The list itself reads in the interface language.');
    }

    /**
     * A product whose template holds an attribute and a feature, with titles in two languages and
     * a free-text value of the product in both.
     *
     * @return array{0: \Thelia\Model\Product, 1: \Thelia\Model\Feature}
     */
    private function productWithAFreeTextFeature(): array
    {
        $connection = $this->getPropelConnection();
        $template = $this->factory->template(['locale' => $this->defaultLang->getLocale(), 'name' => 'Default template name']);
        $template->setLocale($this->otherLang->getLocale())->setName('Other template name')->save($connection);

        $attribute = $this->factory->attribute(['locale' => $this->defaultLang->getLocale(), 'title' => 'Default attribute title']);
        $attribute->setLocale($this->otherLang->getLocale())->setTitle('Other attribute title')->save($connection);
        $feature = $this->factory->feature(['locale' => $this->defaultLang->getLocale(), 'title' => 'Default feature title']);
        $feature->setLocale($this->otherLang->getLocale())->setTitle('Other feature title')->save($connection);

        (new \Thelia\Model\AttributeTemplate())->setTemplateId($template->getId())->setAttributeId($attribute->getId())->setPosition(1)->save($connection);
        (new \Thelia\Model\FeatureTemplate())->setTemplateId($template->getId())->setFeatureId($feature->getId())->setPosition(1)->save($connection);

        $product = $this->factory->product($this->factory->category(), $this->factory->taxRule(), $this->factory->currency(), ['title' => 'A product', 'locale' => $this->defaultLang->getLocale()]);
        $product->setTemplateId($template->getId())->save($connection);

        $featureAv = (new \Thelia\Model\FeatureAv())->setFeatureId($feature->getId());
        $featureAv->setLocale($this->defaultLang->getLocale())->setTitle('Default free text');
        $featureAv->save($connection);
        $featureAv->setLocale($this->otherLang->getLocale())->setTitle('Other free text')->save($connection);
        (new \Thelia\Model\FeatureProduct())
            ->setProductId($product->getId())
            ->setFeatureId($feature->getId())
            ->setFeatureAvId($featureAv->getId())
            ->setIsFreeText(1)
            ->save($connection);

        return [$product, $feature];
    }
}
