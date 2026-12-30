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

namespace BackOfficeDefaultTwigBundle\Tests\Unit\Category;

use PHPUnit\Framework\TestCase;

/** The drag of the category tree runs in the browser: its source is all there is to read here. */
final class CategoryTreeDragTest extends TestCase
{
    public function testTheParentDoesNotHearTheDragOfItsSubcategory(): void
    {
        $script = (string) file_get_contents(\dirname(__DIR__, 3).'/assets/controllers/bo-category-tree_controller.js');

        self::assertMatchesRegularExpression('/\n    onDragStart\(event\) \{(?:(?!\n    \}).)*event\.stopPropagation\(\);/s', $script, 'The nodes are nested: the parent would take the place of the dragged category.');
    }
}
