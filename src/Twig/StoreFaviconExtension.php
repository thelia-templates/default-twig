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

use BackOfficeDefaultTwigBundle\Service\Configuration\StoreFavicon;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `store_favicon()`: the favicon saved under Configuration › Store as `{url, type}`, or null when there is none,
 * so that the head of every back-office page shows the store's icon and keeps the browser's default otherwise.
 */
final class StoreFaviconExtension extends AbstractExtension
{
    public function __construct(
        private readonly StoreFavicon $storeFavicon,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('store_favicon', $this->storeFavicon(...)),
        ];
    }

    /** @return array{url: string, type: string}|null */
    public function storeFavicon(): ?array
    {
        $fileName = $this->storeFavicon->fileName();
        $type = $this->storeFavicon->linkType();
        if ($fileName === null || $type === null) {
            return null;
        }

        // Each upload is saved under a new name: a new icon is fetched again, not taken from the browser cache.
        return [
            'url' => $this->urls->generate('admin.store-media.icon', ['v' => substr(md5($fileName), 0, 12)]),
            'type' => $type,
        ];
    }
}
