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

namespace BackOfficeDefaultTwigBundle\Repository;

use Propel\Runtime\Propel;
use Thelia\Model\Map\ProductSaleElementsTableMap;

/**
 * What the replenishment screen shows of a combination beside the figures of the core: the title
 * of its product, its attribute values and the unit its stock is counted in.
 */
final readonly class ReplenishmentRepository
{
    /**
     * @param list<int> $combinationIds
     *
     * @return array<int, array{product_title: string, label: string, quantity_decimals: int, unit_code: string|null}> by combination id, in one query
     */
    public function labels(array $combinationIds, string $locale): array
    {
        if ([] === $combinationIds) {
            return [];
        }

        $statement = Propel::getServiceContainer()->getReadConnection(ProductSaleElementsTableMap::DATABASE_NAME)->prepare(\sprintf(
            'SELECT pse.id, pse.quantity_decimals, pse.unit_code, COALESCE(pi.title, p.ref) AS product_title,
                    GROUP_CONCAT(COALESCE(avi.title, av.id) ORDER BY ac.attribute_id SEPARATOR \' / \') AS label
             FROM product_sale_elements pse
             INNER JOIN product p ON p.id = pse.product_id
             LEFT JOIN product_i18n pi ON pi.id = p.id AND pi.locale = :locale
             LEFT JOIN attribute_combination ac ON ac.product_sale_elements_id = pse.id
             LEFT JOIN attribute_av av ON av.id = ac.attribute_av_id
             LEFT JOIN attribute_av_i18n avi ON avi.id = ac.attribute_av_id AND avi.locale = :locale
             WHERE pse.id IN (%s)
             GROUP BY pse.id, pse.quantity_decimals, pse.unit_code, product_title',
            implode(', ', array_map(intval(...), $combinationIds)),
        ));
        $statement->bindValue(':locale', $locale);
        $statement->execute();

        $labels = [];

        foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $labels[(int) $row['id']] = [
                'product_title' => (string) $row['product_title'],
                'label' => (string) ($row['label'] ?? ''),
                'quantity_decimals' => max(0, (int) $row['quantity_decimals']),
                'unit_code' => null === $row['unit_code'] ? null : (string) $row['unit_code'],
            ];
        }

        return $labels;
    }
}
