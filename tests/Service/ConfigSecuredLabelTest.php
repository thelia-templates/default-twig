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

namespace BackOfficeDefaultTwigBundle\Tests\Service;

use BackOfficeDefaultTwigBundle\Form\Config\ConfigType;
use Symfony\Component\Form\FormFactoryInterface;
use Thelia\Test\IntegrationTestCase;

/**
 * A secured variable can only be kept from deletion: the label of the checkbox says so
 * and promises no restriction on who edits it.
 */
final class ConfigSecuredLabelTest extends IntegrationTestCase
{
    public function testTheSecuredLabelPromisesNoRestrictionOfModification(): void
    {
        $factory = static::getContainer()->get('form.factory');
        self::assertInstanceOf(FormFactoryInterface::class, $factory);

        $label = (string) $factory->create(ConfigType::class)->createView()->children['secured']->vars['label'];

        self::assertStringContainsStringIgnoringCase('deletion', $label);
        self::assertStringNotContainsStringIgnoringCase('modification', $label);
        self::assertStringNotContainsStringIgnoringCase('super-admin', $label);
    }
}
