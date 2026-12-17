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

namespace BackOfficeDefaultTwigBundle\Tests\Service;

use BackOfficeDefaultTwigBundle\Service\Coupon\CouponConditionsRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Thelia\Test\IntegrationTestCase;

/**
 * Reopening a coupon condition shows the operator it was saved with. A select with no
 * option marked falls back to its first one, and the next save stores the opposite rule.
 */
final class CouponConditionOperatorTest extends IntegrationTestCase
{
    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function conditions(): iterable
    {
        yield 'cart total, greater than or equal' => ['thelia.condition.match_for_total_amount', 'price', '>=', '100'];
        yield 'cart total, equal to' => ['thelia.condition.match_for_total_amount', 'price', '==', '100'];
        yield 'item count, greater than' => ['thelia.condition.match_for_x_articles', 'quantity', '>', '3'];
        yield 'item count, less than or equal' => ['thelia.condition.match_for_x_articles', 'quantity', '<=', '3'];
    }

    #[DataProvider('conditions')]
    public function testTheSavedOperatorIsTheSelectedOne(string $serviceId, string $field, string $operator, string $value): void
    {
        $renderer = static::getContainer()->get(CouponConditionsRenderer::class);
        self::assertInstanceOf(CouponConditionsRenderer::class, $renderer);

        $inputs = ['operator' => $operator, 'value' => $value];
        $post = ['categoryCondition' => $serviceId, $field => $inputs];
        if ('price' === $field) {
            $post['currency'] = ['operator' => '==', 'value' => 'EUR'];
        }
        $condition = $renderer->buildConditionFromRequest(new Request([], $post));
        self::assertNotNull($condition);

        $crawler = new Crawler($renderer->renderExistingInputs($condition, 0));
        $selected = $crawler->filter('select[name="'.$field.'[operator]"] option[selected]');

        self::assertCount(1, $selected, 'Exactly one operator is marked.');
        self::assertSame($operator, $selected->attr('value'));
    }
}
