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

namespace BackOfficeDefaultTwigBundle\Form\Configuration;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Contracts\Translation\TranslatorInterface;
use Thelia\Domain\Quote\Enum\QuoteMode;

/**
 * The quote settings of the shop, saved on their own: they are not part of the store
 * information form, whose address fields are required, so that quotes can be switched
 * on before the address of the shop is filled in.
 */
final class ConfigQuoteSettingsType extends AbstractType
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('quote_mode', ChoiceType::class, [
                'constraints' => [new NotBlank()],
                'label' => $this->translator->trans('Quotes'),
                'help' => $this->translator->trans('Lets a buyer ask for a quote from a cart, and negotiate it with the shop. In the quote-only mode a cart can no longer be ordered straight away.'),
                'choices' => [
                    $this->translator->trans('Disabled — no quote, carts are ordered as they are') => QuoteMode::Disabled->value,
                    $this->translator->trans('Alongside — a buyer may ask for a quote or order the cart straight away') => QuoteMode::Alongside->value,
                    $this->translator->trans('Quote only — a cart is only ordered through a quote') => QuoteMode::Only->value,
                ],
                'placeholder' => false,
            ])
            ->add('quote_validity_days', IntegerType::class, [
                'constraints' => [new NotBlank(), new Range(min: 1, max: 3650)],
                'label' => $this->translator->trans('Validity of a quote (days)'),
                'help' => $this->translator->trans('The number of days a quote can be accepted after it is sent, unless the shop picks another last day when it sends it.'),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'admin.config-quote-settings']);
    }
}
