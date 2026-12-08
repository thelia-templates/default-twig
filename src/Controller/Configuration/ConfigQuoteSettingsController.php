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

namespace BackOfficeDefaultTwigBundle\Controller\Configuration;

use BackOfficeDefaultTwigBundle\Form\Configuration\ConfigQuoteSettingsType;
use BackOfficeDefaultTwigBundle\Service\Admin\AdminAccessChecker;
use BackOfficeDefaultTwigBundle\Service\Admin\AdminFlash;
use BackOfficeDefaultTwigBundle\Service\Admin\AdminFormErrorRenderer;
use BackOfficeDefaultTwigBundle\Service\Admin\AdminFormValidator;
use BackOfficeDefaultTwigBundle\Service\Admin\AdminLogger;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Domain\Quote\Enum\QuoteMode;
use Thelia\Model\ConfigQuery;

/**
 * Saves the quote settings shown on the store information screen. They have their own form
 * and their own action, so that they never depend on the address of the shop being complete.
 */
#[Route('/admin/configuration/store/quotes', name: 'admin.configuration.store.quotes.')]
final class ConfigQuoteSettingsController
{
    private const RESOURCE = AdminResources::STORE;
    public const FORM_NAME = 'thelia_configuration_quote_settings';

    public function __construct(
        private readonly AdminAccessChecker $access,
        private readonly AdminFormValidator $validator,
        private readonly AdminFormErrorRenderer $errorRenderer,
        private readonly AdminLogger $adminLogger,
        private readonly AdminFlash $flash,
        private readonly FormFactoryInterface $formFactory,
        private readonly UrlGeneratorInterface $urls,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/save', name: 'save', methods: ['POST'])]
    public function save(Request $request): Response
    {
        if ($denied = $this->access->check(self::RESOURCE, [], AccessManager::UPDATE)) {
            return $denied;
        }

        $form = self::createForm($this->formFactory);

        try {
            $validated = $this->validator->validate($form);

            foreach ($validated->getData() ?? [] as $name => $value) {
                ConfigQuery::write((string) $name, (string) ($value ?? ''), false);
            }

            $this->adminLogger->log(self::RESOURCE, AccessManager::UPDATE, 'Quote settings changed', null);
            $this->flash->add($request, 'success', $this->translator->trans('Configuration saved successfully.'));
        } catch (\Throwable $exception) {
            $this->errorRenderer->fail(
                $this->translator->trans('Store configuration failed.'),
                $exception,
                $form,
            );
        }

        return new RedirectResponse($this->urls->generate('admin.configuration.store.default'));
    }

    /**
     * The form the store information screen shows, filled with what is stored.
     */
    public static function createForm(FormFactoryInterface $formFactory): FormInterface
    {
        return $formFactory->createNamed(self::FORM_NAME, ConfigQuoteSettingsType::class, self::readData());
    }

    /**
     * @return array{quote_mode: string, quote_validity_days: int}
     */
    public static function readData(): array
    {
        $days = (int) ConfigQuery::read('quote_validity_days', '30');

        return [
            'quote_mode' => QuoteMode::fromConfig((string) ConfigQuery::read('quote_mode', QuoteMode::Disabled->value))->value,
            'quote_validity_days' => $days > 0 ? $days : 30,
        ];
    }
}
