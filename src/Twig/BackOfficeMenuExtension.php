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

use BackOfficeDefaultTwigBundle\DTO\Navigation\NavigationGroup;
use BackOfficeDefaultTwigBundle\DTO\Navigation\NavigationSection;
use BackOfficeDefaultTwigBundle\Service\Navigation\NavigationBuilder;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `backoffice_menu()`: the groups of the side menu for the page being rendered, and
 * `backoffice_menu_section(key)`: one of its sections, for the pages that list the same links.
 */
final class BackOfficeMenuExtension extends AbstractExtension
{
    public function __construct(
        private readonly NavigationBuilder $builder,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('backoffice_menu', $this->menu(...)),
            new TwigFunction('backoffice_menu_section', $this->section(...)),
        ];
    }

    /**
     * @return list<NavigationGroup>
     */
    public function menu(): array
    {
        $request = $this->requestStack->getCurrentRequest();

        return $this->builder->groups(
            $request?->getPathInfo() ?? '',
            $request?->query->all() ?? [],
            $request?->getLocale() ?? 'en_US',
        );
    }

    public function section(string $key): ?NavigationSection
    {
        $request = $this->requestStack->getCurrentRequest();

        return $this->builder->section(
            $key,
            $request?->getPathInfo() ?? '',
            $request?->query->all() ?? [],
            $request?->getLocale() ?? 'en_US',
        );
    }
}
