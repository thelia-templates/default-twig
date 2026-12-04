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

namespace BackOfficeDefaultTwigBundle\Service\Translation;

use Composer\InstalledVersions;

/**
 * Tells whether a directory belongs to a package Composer installed. The next update of the
 * package overwrites what is written there, so the translation editor never writes into it.
 *
 * The project itself is a package of the list, installed at its root: it is left out, or every
 * directory of the project would belong to a package.
 */
final readonly class ComposerPackageDirectories
{
    /** @var \Closure(): list<string> */
    private \Closure $installPaths;

    private string $projectRoot;

    /**
     * @param (\Closure(): list<string>)|null $installPaths the directories Composer installed packages into
     * @param string|null                     $projectRoot  the directory of the root package
     */
    public function __construct(?\Closure $installPaths = null, ?string $projectRoot = null)
    {
        $this->installPaths = $installPaths ?? self::installedPackagePaths(...);
        $this->projectRoot = self::realPath($projectRoot ?? InstalledVersions::getRootPackage()['install_path']);
    }

    public function contains(string $directory): bool
    {
        $directory = self::realPath($directory);

        foreach (($this->installPaths)() as $installPath) {
            $package = self::realPath($installPath);

            if ($package === $this->projectRoot) {
                continue;
            }

            if ($directory === $package || str_starts_with($directory, $package.'/')) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function installedPackagePaths(): array
    {
        $paths = [];

        foreach (InstalledVersions::getInstalledPackages() as $package) {
            $path = InstalledVersions::getInstallPath($package);

            if (null !== $path) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    /**
     * The catalogue directory of a module may not exist yet: the part that exists is resolved
     * (symbolic links, `..`) and the missing part is kept as given.
     */
    private static function realPath(string $path): string
    {
        $missing = '';

        while (!file_exists($path) && \dirname($path) !== $path) {
            $missing = '/'.basename($path).$missing;
            $path = \dirname($path);
        }

        return rtrim(realpath($path) ?: $path, '/').$missing;
    }
}
