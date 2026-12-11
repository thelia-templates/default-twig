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

namespace BackOfficeDefaultTwigBundle\DTO\Navigation;

/**
 * A figure shown at the end of an entry. The figure is drawn for the eye; the sentence read to
 * a screen reader is the same figure said in words, because a bare number says nothing. The
 * accent colour (an order status) is a small dot: the figure itself keeps one readable pair of colours.
 */
final readonly class NavigationBadge
{
    public function __construct(
        public int $count,
        public string $spokenText,
        public string $testId,
        public ?string $accentColor = null,
    ) {
    }
}
