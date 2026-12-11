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

    /**
     * What each active supplier still ordered from asks for each combination: the price of its
     * link, its minimum, its pack, its reference for the article and its lead time. The screen carries them so a change of supplier on a line is
     * priced and rounded without a request.
     *
     * @param list<int> $combinationIds
     *
     * @return array<int, array<int, array{price: float|null, minimum: float|null, pack: float|null, supplier_ref: string|null, lead_days: int|null}>> by combination id then supplier id, in one query
     */
    public function linkTerms(array $combinationIds): array
    {
        if ([] === $combinationIds) {
            return [];
        }

        $statement = Propel::getServiceContainer()->getReadConnection(ProductSaleElementsTableMap::DATABASE_NAME)->prepare(\sprintf(
            'SELECT link.product_sale_elements_id, link.supplier_id, link.price, link.minimum_quantity, link.pack_quantity,
                    link.supplier_ref, COALESCE(link.lead_time_days, supplier.lead_time_days)
             FROM product_sale_elements_supplier link
             INNER JOIN supplier ON supplier.id = link.supplier_id AND supplier.active = 1
             WHERE link.do_not_reorder = 0 AND link.product_sale_elements_id IN (%s)',
            implode(', ', array_map(intval(...), $combinationIds)),
        ));
        $statement->execute();

        $terms = [];

        foreach ($statement->fetchAll(\PDO::FETCH_NUM) as $row) {
            $terms[(int) $row[0]][(int) $row[1]] = [
                'price' => null === $row[2] ? null : (float) $row[2],
                'minimum' => null === $row[3] ? null : (float) $row[3],
                'pack' => null === $row[4] ? null : (float) $row[4],
                'supplier_ref' => null === $row[5] || '' === $row[5] ? null : (string) $row[5],
                'lead_days' => null === $row[6] ? null : max(0, (int) $row[6]),
            ];
        }

        return $terms;
    }
}
