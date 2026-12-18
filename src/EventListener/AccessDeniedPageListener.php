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

namespace BackOfficeDefaultTwigBundle\EventListener;

use BackOfficeDefaultTwigBundle\Service\Admin\LazyPageResponse;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Draws the page of a refused screen while its request is still the current one.
 *
 * Once the kernel has filtered the response it pops the request: the administrator, the locale of
 * the session and so the menu and the language of the layout are gone. An answer that nobody
 * returns is never drawn, so it leaves the flash messages alone.
 */
#[AsEventListener(event: KernelEvents::RESPONSE, priority: 100)]
final readonly class AccessDeniedPageListener
{
    public function __invoke(ResponseEvent $event): void
    {
        $response = $event->getResponse();

        if ($event->isMainRequest() && $response instanceof LazyPageResponse) {
            $response->draw();
        }
    }
}
