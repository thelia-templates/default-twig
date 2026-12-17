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

use Propel\Runtime\Propel;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Thelia\Model\ConfigQuery;
use Thelia\Model\Message;
use Thelia\Model\MessageQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The e-mail messages: editing the subject of a message keeps the template files it names,
 * or the e-mail has no body left and is no longer sent.
 */
final class MessageTemplateFilesTest extends WebIntegrationTestCase
{
    private AdminSessionInjector $injector;

    protected function setUp(): void
    {
        parent::setUp();

        if (ConfigQuery::read('active-admin-template') !== 'default-twig') {
            self::markTestSkipped('The Twig back-office is not the active admin template of the test shop: its routes are not registered.');
        }

        Propel::disableInstancePooling();

        $this->injector = new AdminSessionInjector();
        $this->getService(EventDispatcherInterface::class)->addSubscriber($this->injector);

        $admin = (new FixtureFactory($this->getPropelConnection()))->admin();
        $admin->eraseCredentials();
        $this->injector->setAdmin($admin);
    }

    protected function tearDown(): void
    {
        Propel::enableInstancePooling();

        if (isset($this->injector)) {
            $this->getService(EventDispatcherInterface::class)->removeSubscriber($this->injector);
            $this->injector->clear();
        }

        parent::tearDown();
    }

    public function testTheSelectsOpenOnTheTemplateFilesTheMessageNames(): void
    {
        $message = $this->message('b1_template_files');

        $crawler = $this->client->request('GET', '/admin/configuration/messages/update/'.$message->getId());

        self::assertSame('order_confirmation.html', $this->selected($crawler, 'html_template_file_name'));
        self::assertSame('order_confirmation.txt', $this->selected($crawler, 'text_template_file_name'), 'The text files are offered in the text list.');
    }

    public function testEditingOnlyTheSubjectKeepsTheTemplateFiles(): void
    {
        $message = $this->message('b1_subject_only');

        $crawler = $this->client->request('GET', '/admin/configuration/messages/update/'.$message->getId());
        $form = $crawler->filter('[data-testid="message-edit-form"]')->form();
        $form['thelia_message_update[subject]'] = 'A new subject';
        $this->client->submit($form);

        $saved = MessageQuery::create()->findPk($message->getId());
        self::assertNotNull($saved);
        self::assertSame('order_confirmation.html', $saved->getHtmlTemplateFileName());
        self::assertSame('order_confirmation.txt', $saved->getTextTemplateFileName());
        self::assertSame('A new subject', $saved->setLocale('en_US')->getSubject());
    }

    public function testAFileTheThemeDoesNotHoldIsKeptToo(): void
    {
        $message = $this->message('b1_module_file', 'module-mail.html', 'module-mail.txt');

        $crawler = $this->client->request('GET', '/admin/configuration/messages/update/'.$message->getId());
        $form = $crawler->filter('[data-testid="message-edit-form"]')->form();
        $form['thelia_message_update[subject]'] = 'Still the module file';
        $this->client->submit($form);

        $saved = MessageQuery::create()->findPk($message->getId());
        self::assertNotNull($saved);
        self::assertSame('module-mail.html', $saved->getHtmlTemplateFileName());
        self::assertSame('module-mail.txt', $saved->getTextTemplateFileName());
    }

    public function testChoosingNoTemplateFileStillEmptiesIt(): void
    {
        $message = $this->message('b1_no_file');

        $crawler = $this->client->request('GET', '/admin/configuration/messages/update/'.$message->getId());
        $form = $crawler->filter('[data-testid="message-edit-form"]')->form();
        $form['thelia_message_update[html_template_file_name]']->select('');
        $form['thelia_message_update[html_message]'] = 'Written here';
        $this->client->submit($form);

        $saved = MessageQuery::create()->findPk($message->getId());
        self::assertNotNull($saved);
        self::assertContains($saved->getHtmlTemplateFileName(), [null, ''], 'The administrator can still choose the message written below.');
        self::assertSame('order_confirmation.txt', $saved->getTextTemplateFileName());
    }

    private function message(string $name, string $html = 'order_confirmation.html', string $text = 'order_confirmation.txt'): Message
    {
        $message = new Message();
        $message->setName($name)->setSecured(0)
            ->setHtmlTemplateFileName($html)
            ->setTextTemplateFileName($text)
            ->setLocale('en_US')->setTitle('Test message')->setSubject('Subject');
        $message->save($this->getPropelConnection());

        return $message;
    }

    private function selected(\Symfony\Component\DomCrawler\Crawler $crawler, string $field): ?string
    {
        $option = $crawler->filter('select[name="thelia_message_update['.$field.']"] option[selected]');

        return $option->count() > 0 ? (string) $option->attr('value') : null;
    }
}
