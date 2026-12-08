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
namespace BackOfficeDefaultTwigBundle\Tests\Unit\Admin;

use BackOfficeDefaultTwigBundle\Service\Admin\AssetCopyDirectories;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * "Flush assets" never reaches the compiled assets of the back office, which asset-map:compile
 * writes to assets/backoffice: on a filesystem that ignores the case, that is assets/backOffice.
 * The paths are compared the way such a filesystem does, without their case.
 */
final class AssetCopyDirectoriesTest extends TestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir().'/asset-copies-'.uniqid('', true);
        $filesystem = new Filesystem();
        $filesystem->mkdir([
            $this->projectDir.'/templates/backOffice/default-twig',
            $this->projectDir.'/templates/backOffice/another-admin',
            $this->projectDir.'/templates/frontOffice/flexy',
        ]);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testNoDirectoryOfTheFlushIsTheCompiledNamespaceOfTheBackOfficeOrContainsIt(): void
    {
        $compiled = strtolower('/web/assets/backoffice');

        foreach ((new AssetCopyDirectories($this->projectDir))->in('/web/assets') as $directory) {
            $directory = strtolower(rtrim($directory, '/'));

            self::assertNotSame($compiled, $directory, 'This directory is the compiled assets on a filesystem that ignores the case.');
            self::assertFalse(str_starts_with($compiled.'/', $directory.'/'), $directory.' contains the compiled assets on such a filesystem.');
        }
    }

    public function testTheCopiesOfEveryTemplateAreStillFlushed(): void
    {
        self::assertEqualsCanonicalizing(
            ['/web/assets/frontOffice', '/web/assets/pdf', '/web/assets/email', '/web/assets/backOffice/default-twig', '/web/assets/backOffice/another-admin'],
            (new AssetCopyDirectories($this->projectDir))->in('/web/assets/'),
        );
    }
}
