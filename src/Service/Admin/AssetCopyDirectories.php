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

namespace BackOfficeDefaultTwigBundle\Service\Admin;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Thelia\Core\Template\TemplateDefinition;

/**
 * The directories of the web assets that Thelia copies again when a page needs them: the assets
 * of the modules and of the templates, under assets/<template type>/<template>/.
 *
 * The compiled assets of the back office are written to assets/backoffice by asset-map:compile.
 * On a filesystem that ignores the case (macOS, Windows) that is assets/backOffice, the directory
 * of the copies of the back office templates: it is never emptied as a whole, only the directory
 * of each back office template in it.
 */
final readonly class AssetCopyDirectories
{
    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private string $projectDir,
    ) {
    }

    /**
     * @return list<string>
     */
    public function in(string $assetsDirectory): array
    {
        $assetsDirectory = rtrim($assetsDirectory, '/\\').\DIRECTORY_SEPARATOR;
        $directories = [];

        foreach ([TemplateDefinition::FRONT_OFFICE_SUBDIR, TemplateDefinition::PDF_SUBDIR, TemplateDefinition::EMAIL_SUBDIR] as $type) {
            $directories[] = $assetsDirectory.$type;
        }

        foreach ($this->backOfficeTemplates() as $template) {
            $directories[] = $assetsDirectory.TemplateDefinition::BACK_OFFICE_SUBDIR.\DIRECTORY_SEPARATOR.$template;
        }

        return $directories;
    }

    /**
     * @return list<string>
     */
    private function backOfficeTemplates(): array
    {
        $names = array_map('basename', glob($this->projectDir.\DIRECTORY_SEPARATOR.'templates'.\DIRECTORY_SEPARATOR.TemplateDefinition::BACK_OFFICE_SUBDIR.\DIRECTORY_SEPARATOR.'*', \GLOB_ONLYDIR) ?: []);

        return array_values($names);
    }
}
