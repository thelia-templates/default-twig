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

namespace BackOfficeDefaultTwigBundle\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `backoffice_menu()`: the groups of the side menu for the page being rendered, and
 * `backoffice_menu_section(key)`: one of its sections, for the pages that list the same links.
 * The work is done by {@see BackOfficeMenuRuntime}, loaded when a template first asks.
 */
final class BackOfficeMenuExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('backoffice_menu', [BackOfficeMenuRuntime::class, 'menu']),
            new TwigFunction('backoffice_menu_section', [BackOfficeMenuRuntime::class, 'section']),
        ];
    }
}
