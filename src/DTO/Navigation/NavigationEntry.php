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

final readonly class NavigationEntry
{
    public function __construct(
        public string $label,
        public string $url,
        public NavigationMatch $match,
        public ?string $testId = null,
        public ?string $htmlId = null,
        public ?string $icon = null,
        public ?NavigationBadge $badge = null,
        public bool $separatorBefore = false,
        public bool $current = false,
    ) {
    }

    public function withSeparatorBefore(): self
    {
        return new self(
            $this->label,
            $this->url,
            $this->match,
            $this->testId,
            $this->htmlId,
            $this->icon,
            $this->badge,
            true,
            $this->current,
        );
    }

    public function markedCurrent(bool $current): self
    {
        return new self(
            $this->label,
            $this->url,
            $this->match,
            $this->testId,
            $this->htmlId,
            $this->icon,
            $this->badge,
            $this->separatorBefore,
            $current,
        );
    }
}
