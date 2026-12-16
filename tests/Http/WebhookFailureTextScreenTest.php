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
use Symfony\Component\Translation\TranslatableMessage;
use Thelia\Core\Translation\StoredMessage;
use Thelia\Domain\Webhook\WebhookStatus;
use Thelia\Model\ConfigQuery;
use Thelia\Model\WebhookDelivery;
use Thelia\Model\WebhookSubscription;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * Why a webhook failed is stored as a message and read in the language of the back
 * office; a text an earlier version wrote is shown as it is.
 */
final class WebhookFailureTextScreenTest extends WebIntegrationTestCase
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
        $admin = (new FixtureFactory($this->getPropelConnection()))->admin();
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

    public function testTheFailureIsShownInTheLanguageOfTheBackOffice(): void
    {
        $subscription = $this->subscriptionInError(StoredMessage::encode(new TranslatableMessage(
            'The last delivery failed after %attempts attempts. %reason',
            ['%attempts' => 5, '%reason' => new TranslatableMessage('The address refused the connection.')],
        ), ['kind' => 'connection_refused']));
        $delivery = $this->failedDelivery($subscription, StoredMessage::encode(new TranslatableMessage('The address refused the connection.'), ['kind' => 'connection_refused']));

        $french = 'La dernière livraison a échoué après 5 tentatives. L\'adresse a refusé la connexion.';
        self::assertStringContainsString($french, $this->text('/admin/configuration/webhooks/update/'.$subscription->getId().'?lang=fr', '[data-testid="webhook-error-banner"]'));
        self::assertStringContainsString($french, $this->text('/admin/configuration/webhooks?lang=fr', '[data-testid="datatable-webhooks-cell-failure"]'));
        self::assertSame('L\'adresse a refusé la connexion.', $this->text('/admin/configuration/webhooks/deliveries/'.$delivery->getId().'?lang=fr', '[data-testid="webhook-delivery-answer"]'));

        self::assertStringContainsString(
            'The last delivery failed after 5 attempts. The address refused the connection.',
            $this->text('/admin/configuration/webhooks/update/'.$subscription->getId().'?lang=en', '[data-testid="webhook-error-banner"]'),
        );
        self::assertSame('The address refused the connection.', $this->text('/admin/configuration/webhooks/deliveries/'.$delivery->getId().'?lang=en', '[data-testid="webhook-delivery-answer"]'));
    }

    public function testATextWrittenBeforeIsShownAsItIs(): void
    {
        $subscription = $this->subscriptionInError('Delivery 0f3a failed after 5 attempts.');
        $delivery = $this->failedDelivery($subscription, 'Symfony\Component\HttpClient\Exception\TransportException');

        self::assertStringContainsString('Delivery 0f3a failed after 5 attempts.', $this->text('/admin/configuration/webhooks/update/'.$subscription->getId().'?lang=fr', '[data-testid="webhook-error-banner"]'));
        self::assertSame('Symfony\Component\HttpClient\Exception\TransportException', $this->text('/admin/configuration/webhooks/deliveries/'.$delivery->getId().'?lang=fr', '[data-testid="webhook-delivery-answer"]'));
    }

    private function text(string $url, string $selector): string
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful($url);

        return trim((string) preg_replace('/\s+/u', ' ', $crawler->filter($selector)->first()->text('')));
    }

    private function subscriptionInError(string $reason): WebhookSubscription
    {
        $subscription = (new WebhookSubscription())
            ->setTitle('Failing receiver')
            ->setUrl('https://hooks.example.com/in')
            ->setSecret(bin2hex(random_bytes(32)))
            ->setEvents('["order.created"]')
            ->setPayloadMode(WebhookStatus::PAYLOAD_FULL)
            ->setStatus(WebhookStatus::SUBSCRIPTION_ERROR)
            ->setFailureReason($reason)
            ->setFailedAt(new \DateTimeImmutable());
        $subscription->save($this->getPropelConnection());

        return $subscription;
    }

    private function failedDelivery(WebhookSubscription $subscription, string $answer): WebhookDelivery
    {
        $delivery = (new WebhookDelivery())
            ->setWebhookSubscription($subscription)
            ->setEvent('order.created')
            ->setDeliveryUuid(bin2hex(random_bytes(18)))
            ->setPayload('{"id":"x"}')
            ->setStatus(WebhookStatus::DELIVERY_FAILED)
            ->setAttempts(5)
            ->setResponseBody($answer);
        $delivery->save($this->getPropelConnection());

        return $delivery;
    }
}
