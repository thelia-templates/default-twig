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
use Thelia\Domain\Payment\Enum\OrderPaymentPartState;
use Thelia\Model\ConfigQuery;
use Thelia\Model\Order;
use Thelia\Model\OrderPaymentPart;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use Thelia\Tests\Support\BackOffice\AdminSessionInjector;

/**
 * The total weight and the amounts of the payment parts of the order sheet are written the
 * way the language of the back office writes numbers, not with a fixed separator.
 */
final class OrderDetailFiguresLocaleTest extends WebIntegrationTestCase
{
    private AdminSessionInjector $injector;

    private FixtureFactory $factory;

    protected function setUp(): void
    {
        parent::setUp();

        // TODO remove once thelia/core 3.3 is required.
        if (!class_exists(OrderPaymentPart::class)) {
            self::markTestSkipped('Needs the stored payment methods of Thelia 3.3.');
        }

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
            $this->getService(EventDispatcherInterface::class)->removeSubscriber($this->injector);
            $this->injector->clear();
        }

        parent::tearDown();
    }

    public function testTheFiguresFollowTheEnglishTypographyOfTheBackOffice(): void
    {
        $order = $this->orderOfTwoAndAHalfKilosPaidInOnePart('1234.500000');

        $crawler = $this->client->request('GET', '/admin/order/update/'.$order->getId().'?lang=en');
        self::assertResponseStatusCodeSame(200);

        self::assertSame('2.50 kg', $this->text($crawler->filter('[data-testid="order-totals-weight"]')->text()));
        self::assertStringContainsString('€1,234.50', $this->text($crawler->filter('[data-testid="order-payment-part"]')->text()));
    }

    public function testTheFiguresFollowTheFrenchTypographyInFrench(): void
    {
        $order = $this->orderOfTwoAndAHalfKilosPaidInOnePart('1234.500000');

        $crawler = $this->client->request('GET', '/admin/order/update/'.$order->getId().'?lang=fr');
        self::assertResponseStatusCodeSame(200);

        self::assertMatchesRegularExpression('/^2,50 kg$/u', $this->text($crawler->filter('[data-testid="order-totals-weight"]')->text()));
        self::assertMatchesRegularExpression(
            '/1[\x{202F}\x{00A0} ]234,50[\x{202F}\x{00A0} ]€/u',
            $this->text($crawler->filter('[data-testid="order-payment-part"]')->text()),
        );
    }

    private function orderOfTwoAndAHalfKilosPaidInOnePart(string $amount): Order
    {
        $order = $this->factory->order();
        $this->factory->orderProduct($order, ['quantity' => 2])
            ->setWeight('1.25')
            ->save($this->getPropelConnection());

        (new OrderPaymentPart())
            ->setOrderId((int) $order->getId())
            ->setPaymentModuleId($this->factory->paymentModule()->getId())
            ->setAmount($amount)
            ->setState(OrderPaymentPartState::SETTLED->value)
            ->setIsPrimary(true)
            ->setPosition(0)
            ->save($this->getPropelConnection());

        return $order;
    }

    private function text(string $text): string
    {
        return trim((string) preg_replace('/[ \t\r\n]+/', ' ', $text));
    }
}
