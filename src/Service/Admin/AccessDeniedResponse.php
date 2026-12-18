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

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The answer to an administrator who opens a screen their profile does not allow.
 *
 * A page the administrator navigated to is answered with the back-office layout, its menu and a way
 * back, with the 403 status kept. A request made by a script, a form post or a fragment of a page
 * keeps the short sentence: a whole page would be injected in the middle of another one.
 */
final readonly class AccessDeniedResponse
{
    public const TEMPLATE = '@BackOfficeDefaultTwig/access-denied.html.twig';

    public function __construct(
        private Environment $twig,
        private TranslatorInterface $translator,
        private RequestStack $requestStack,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function create(): Response
    {
        $message = $this->translator->trans("Sorry, you're not allowed to perform this action");

        if (!$this->isPageNavigation($this->requestStack->getCurrentRequest())) {
            return new Response($message, Response::HTTP_FORBIDDEN);
        }

        // Drawn when the answer is sent, not before: the layout reads (and so empties) the flash
        // messages of the session, and a caller that only wants to know the access is denied would
        // otherwise make the next page lose its messages.
        return new LazyPageResponse(fn (): string => $this->render($message), $message, Response::HTTP_FORBIDDEN);
    }

    private function render(string $message): string
    {
        try {
            return $this->twig->render(self::TEMPLATE, ['message' => $message]);
        } catch (\Throwable $failure) {
            // The refusal itself must never turn into a server error.
            $this->logger->error(\sprintf('The access denied page could not be rendered: %s', $failure->getMessage()), ['exception' => $failure]);

            return $message;
        }
    }

    private function isPageNavigation(?Request $request): bool
    {
        return null !== $request
            && $request === $this->requestStack->getMainRequest()
            && $request->isMethodSafe()
            && !$request->isXmlHttpRequest()
            && !$request->headers->has('Turbo-Frame')
            && 'html' === $request->getPreferredFormat('html');
    }
}
