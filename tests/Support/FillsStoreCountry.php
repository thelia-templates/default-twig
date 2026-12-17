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

namespace BackOfficeDefaultTwigBundle\Tests\Support;

use Thelia\Model\CountryQuery;

/**
 * The store form no longer preselects a country when none is saved: a test that submits it picks one.
 */
trait FillsStoreCountry
{
    /**
     * @return array<string, string>
     */
    private static function storeCountryField(string $isoAlpha2 = 'FR'): array
    {
        $country = CountryQuery::create()->findOneByIsoalpha2($isoAlpha2)
            ?? throw new \RuntimeException(\sprintf('The country %s is not seeded.', $isoAlpha2));

        return ['thelia_configuration_store[store_country]' => (string) $country->getId()];
    }
}
