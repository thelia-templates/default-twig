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

use Symfony\Component\HttpFoundation\Response;

/**
 * A response whose body is drawn the first time it is read, or by AccessDeniedPageListener once it
 * is the answer of the request.
 *
 * The status and the headers are known at once; the page, which consumes the flash messages of the
 * session, only when somebody actually asks for it.
 */
final class LazyPageResponse extends Response
{
    private bool $drawn = false;

    /**
     * @param \Closure(): string $draw
     */
    public function __construct(private readonly \Closure $draw, string $fallback, int $status)
    {
        parent::__construct($fallback, $status);
    }

    public function getContent(): string|false
    {
        $this->draw();

        return parent::getContent();
    }

    public function sendContent(): static
    {
        $this->draw();

        return parent::sendContent();
    }

    public function draw(): void
    {
        if ($this->drawn) {
            return;
        }
        $this->drawn = true;
        $this->setContent(($this->draw)());
    }
}
