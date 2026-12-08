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

namespace BackOfficeDefaultTwigBundle\Service\Configuration;

use Thelia\Model\ConfigQuery;

/**
 * The favicon saved under Configuration › Store (`favicon_file`), as the back office prints it in the head of its pages.
 */
final readonly class StoreFavicon
{
    /** The `type` of the `<link rel="icon">`, from the extension the file was saved with. */
    private const LINK_TYPES = [
        'png' => 'image/png',
        'ico' => 'image/x-icon',
        'svg' => 'image/svg+xml',
        'gif' => 'image/gif',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
    ];

    /** The saved file name, or null when none is saved or the file is no longer on disk. */
    public function fileName(): ?string
    {
        $fileName = ConfigQuery::read('favicon_file');
        if (!\is_string($fileName) || $fileName === '' || !is_file($this->directory().\DIRECTORY_SEPARATOR.$fileName)) {
            return null;
        }

        return $fileName;
    }

    public function path(): ?string
    {
        $fileName = $this->fileName();

        return $fileName === null ? null : $this->directory().\DIRECTORY_SEPARATOR.$fileName;
    }

    /** The type of the saved favicon, or null when there is none or its extension is not an image type a browser shows as an icon. */
    public function linkType(): ?string
    {
        $fileName = $this->fileName();

        return $fileName === null ? null : (self::LINK_TYPES[strtolower(pathinfo($fileName, \PATHINFO_EXTENSION))] ?? null);
    }

    private function directory(): string
    {
        $configured = ConfigQuery::read('images_library_path');
        $base = \is_string($configured) && $configured !== ''
            ? THELIA_ROOT.$configured
            : THELIA_LOCAL_DIR.'media'.\DIRECTORY_SEPARATOR.'images';

        return $base.\DIRECTORY_SEPARATOR.'store';
    }
}
