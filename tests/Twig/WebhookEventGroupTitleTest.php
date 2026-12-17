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

namespace BackOfficeDefaultTwigBundle\Tests\Twig;

use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Thelia\Test\IntegrationTestCase;
use Twig\Environment;

/**
 * The events of a webhook are grouped under a readable title: a module that publishes
 * its own events (`cms_page.*`) does not show the raw prefix of its domain.
 */
final class WebhookEventGroupTitleTest extends IntegrationTestCase
{
    public function testAModuleDomainIsTitledWithoutItsRawPrefix(): void
    {
        $html = $this->renderFields(['order.created', 'cms_page.published', 'cms_form.submitted', 'shipping_zone.updated']);

        self::assertStringNotContainsString('Cms_page', $html);
        self::assertStringNotContainsString('Cms_form', $html);
        self::assertStringContainsString('CMS pages', $html);
        self::assertStringContainsString('CMS forms', $html);
        self::assertStringContainsString('Shipping zone', $html, 'An unknown domain loses its underscore.');
        self::assertStringNotContainsString('Shipping_zone', $html);
    }

    /**
     * @param list<string> $events
     */
    private function renderFields(array $events): string
    {
        $twig = static::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $factory = static::getContainer()->get('form.factory');
        self::assertInstanceOf(FormFactoryInterface::class, $factory);

        $form = $factory->createBuilder(FormType::class)
            ->add('title', TextType::class)
            ->add('url', TextType::class)
            ->add('events', ChoiceType::class, ['choices' => array_combine($events, $events), 'multiple' => true, 'expanded' => true])
            ->add('payload_mode', TextType::class)
            ->add('status', TextType::class)
            ->getForm();

        return $twig->render('@BackOfficeDefaultTwig/configuration/webhook/_fields.html.twig', ['form' => $form->createView()]);
    }
}
