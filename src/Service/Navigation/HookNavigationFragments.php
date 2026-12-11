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

namespace BackOfficeDefaultTwigBundle\Service\Navigation;

use BackOfficeDefaultTwigBundle\Twig\HookExtension;

final readonly class HookNavigationFragments implements NavigationHooks
{
    public function __construct(private HookExtension $hooks)
    {
    }

    public function fragments(string $hookName): array
    {
        $fragments = [];

        foreach ($this->hooks->renderHookBlock($hookName, ['fields' => 'id,class,url,title']) as $fragment) {
            $url = (string) $fragment->get('url');
            $title = (string) $fragment->get('title');

            if ('' === $url || '' === $title) {
                continue;
            }

            $id = (string) $fragment->get('id');
            $fragments[] = ['url' => $url, 'title' => $title, 'id' => '' === $id ? null : $id];
        }

        return $fragments;
    }
}
