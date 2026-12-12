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

namespace BackOfficeDefaultTwigBundle\Controller\Reporting;

use BackOfficeDefaultTwigBundle\Service\Admin\AdminAccessChecker;
use BackOfficeDefaultTwigBundle\Service\Purchasing\OverstockScreens;
use BackOfficeDefaultTwigBundle\Service\Report\StockReportProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Thelia\Core\Security\AccessManager;
use Twig\Environment;

/**
 * Reports > Stock report > Overstock tab: the items whose stock, plus what the supplier orders in progress still expect,
 * covers more days of forecast sales than the duration chosen, with the surplus and, for the
 * administrators who see the purchase prices, its value.
 */
final class OverstockReportController
{
    private const TEMPLATE = '@BackOfficeDefaultTwig/reports/overstock.html.twig';

    public function __construct(
        private readonly AdminAccessChecker $access,
        private readonly OverstockScreens $overstock,
        private readonly StockReportProvider $stockReports,
        private readonly Environment $twig,
    ) {
    }

    #[Route('/admin/reports/overstock', name: OverstockScreens::ROUTE, methods: ['GET'])]
    public function report(Request $request): Response
    {
        if ($denied = $this->access->check(OverstockScreens::RESOURCE, [], AccessManager::VIEW)) {
            return $denied;
        }

        $report = $this->overstock->report(
            $request->query->has('days') && '' !== $request->query->getString('days') ? $request->query->getString('days') : null,
            $request->query->getString('sort') ?: null,
            $request->query->getString('direction') ?: null,
            $request->query->getInt('page', 1),
            $request->getLocale(),
        );

        return new Response($this->twig->render(self::TEMPLATE, [
            'report' => $report,
            // The overstock is a tab of the stock report: the same bar, this tab active.
            'stock_tabs' => $this->stockReports->tabs(StockReportProvider::TAB_OVERSTOCK, null, [], true),
        ]));
    }
}
