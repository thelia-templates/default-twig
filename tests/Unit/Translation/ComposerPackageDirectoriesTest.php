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

namespace BackOfficeDefaultTwigBundle\Tests\Unit\Translation;

use BackOfficeDefaultTwigBundle\Service\Translation\ComposerPackageDirectories;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The translation editor writes no catalogue into a package Composer installed: its next
 * update would overwrite it. The project itself, installed at its root, is no such package.
 */
final class ComposerPackageDirectoriesTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/bo-composer-packages-'.uniqid('', true);
        $filesystem = new Filesystem();
        $filesystem->mkdir([
            $this->root.'/vendor/thelia/modules/Cheque/I18n/frontOffice/default',
            $this->root.'/vendor/thelia/modules/ChequeExtra/I18n',
            $this->root.'/local/modules/ShopModule/I18n',
            $this->root.'/core/lib/Thelia/Config/I18n',
            $this->root.'/vendor/thelia',
        ]);
        $filesystem->symlink($this->root.'/core', $this->root.'/vendor/thelia/core');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    public function testTheCataloguesOfAModuleComposerInstalledBelongToItsPackage(): void
    {
        $packages = $this->packages();

        self::assertTrue($packages->contains($this->root.'/vendor/thelia/modules/Cheque/I18n/frontOffice/default'));
        self::assertTrue($packages->contains($this->root.'/vendor/thelia/modules/Cheque'));
    }

    public function testACatalogueDirectoryNotCreatedYetBelongsToThePackageAroundIt(): void
    {
        self::assertTrue($this->packages()->contains($this->root.'/vendor/thelia/modules/Cheque/I18n/email/default'));
        self::assertTrue(
            $this->packages()->contains($this->root.'/vendor/thelia/core/lib/Thelia/Config/I18n/email/default'),
            'Read through the link Composer made, the directory is still in the package it links to.',
        );
    }

    public function testAModuleOfTheProjectBelongsToNoPackageThoughTheProjectIsOneOfTheList(): void
    {
        self::assertFalse($this->packages()->contains($this->root.'/local/modules/ShopModule/I18n'));
    }

    public function testAPackageNamedLikeTheStartOfAnotherDoesNotHoldIt(): void
    {
        $packages = new ComposerPackageDirectories(
            fn (): array => [$this->root, $this->root.'/vendor/thelia/modules/Cheque'],
            $this->root,
        );

        self::assertFalse($packages->contains($this->root.'/vendor/thelia/modules/ChequeExtra/I18n'));
    }

    public function testAPackageLinkedFromVendorHoldsTheDirectoriesItLinksTo(): void
    {
        self::assertTrue($this->packages()->contains($this->root.'/core/lib/Thelia/Config/I18n'));
    }

    private function packages(): ComposerPackageDirectories
    {
        return new ComposerPackageDirectories(
            fn (): array => [
                $this->root.'/',
                $this->root.'/vendor/thelia/modules/Cheque',
                $this->root.'/vendor/thelia/modules/../modules/ChequeExtra',
                $this->root.'/vendor/thelia/core',
            ],
            $this->root,
        );
    }
}
