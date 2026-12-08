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

namespace BackOfficeDefaultTwigBundle\Controller\Configuration;

use BackOfficeDefaultTwigBundle\Service\Admin\AdminAccessChecker;
use BackOfficeDefaultTwigBundle\Service\Configuration\StoreFavicon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Model\ConfigQuery;

/**
 * Serves the store media (logo, banner, favicon) uploaded through the
 * `/admin/configuration/store` form. The files live under
 * `local/media/images/store/` which is not publicly exposed, so we proxy
 * them behind an admin route guarded by the STORE access voter; the favicon
 * alone is also served without a session, for the head of the login page.
 */
#[Route('/admin/store-media', name: 'admin.store-media.')]
final class StoreMediaController
{
    private const FIELD_TO_CONFIG = [
        'logo' => 'logo_file',
        'banner' => 'banner_file',
        'favicon' => 'favicon_file',
    ];

    /** Raster types shown in the page; anything else stored under a store media name is downloaded. */
    private const INLINE_MIME_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/x-icon', 'image/vnd.microsoft.icon'];

    public function __construct(
        private readonly AdminAccessChecker $access,
        private readonly StoreFavicon $storeFavicon,
    ) {
    }

    #[Route('/{field}', name: 'show', methods: ['GET'], requirements: ['field' => 'logo|banner|favicon'])]
    public function show(Request $request, string $field): Response
    {
        // Every page of the back office loads the logo as an image: the core would keep it as the page to come back to
        // (RequestListener::registerPreviousUrl()), and a module sending the admin back there after a save would show
        // the image instead of the page.
        $request->attributes->set('_previous_url', 'dont-save');

        if ($denied = $this->access->check(AdminResources::STORE, [], AccessManager::VIEW)) {
            return $denied;
        }

        $filename = ConfigQuery::read(self::FIELD_TO_CONFIG[$field]);
        if (!\is_string($filename) || $filename === '') {
            throw new NotFoundHttpException(\sprintf('No %s configured.', $field));
        }

        $absolutePath = $this->uploadDirectory().\DIRECTORY_SEPARATOR.$filename;
        if (!is_file($absolutePath)) {
            throw new NotFoundHttpException(\sprintf('Stored %s file is missing on disk.', $field));
        }

        return $this->serve($absolutePath);
    }

    /**
     * The favicon saved under Configuration › Store, linked from the head of every back-office page. The login page
     * links it too, so it is served without a session: the storefront publishes the same file to every visitor.
     */
    #[Route('/icon', name: 'icon', methods: ['GET'])]
    public function icon(Request $request): Response
    {
        $request->attributes->set('_previous_url', 'dont-save');

        $absolutePath = $this->storeFavicon->path();
        if ($absolutePath === null) {
            throw new NotFoundHttpException('No favicon configured.');
        }

        return $this->serve($absolutePath);
    }

    private function serve(string $absolutePath): BinaryFileResponse
    {
        $response = new BinaryFileResponse($absolutePath);
        // Behind an admin route: no shared cache may keep a copy.
        $response->setPrivate();
        $response->setMaxAge(300);
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        $mimeType = (string) $response->getFile()->getMimeType();

        if ($mimeType === 'image/svg+xml') {
            // Opened on its own, the drawing renders as an image and nothing else.
            $response->headers->set('Content-Type', $mimeType);
            $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox");
        } elseif (!\in_array($mimeType, self::INLINE_MIME_TYPES, true)) {
            $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, basename($absolutePath));
        } else {
            $response->headers->set('Content-Type', $mimeType);
        }

        return $response;
    }

    private function uploadDirectory(): string
    {
        $configured = ConfigQuery::read('images_library_path');
        $base = \is_string($configured) && $configured !== ''
            ? THELIA_ROOT.$configured
            : THELIA_LOCAL_DIR.'media'.\DIRECTORY_SEPARATOR.'images';

        return $base.\DIRECTORY_SEPARATOR.'store';
    }
}
