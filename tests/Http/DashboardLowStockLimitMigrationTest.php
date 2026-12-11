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

namespace BackOfficeDefaultTwigBundle\Tests\Http;

use BackOfficeDefaultTwigBundle\Service\Dashboard\DashboardStatsProvider;
use Propel\Runtime\Connection\ConnectionInterface;
use Propel\Runtime\Propel;
use Thelia\Model\ConfigQuery;
use Thelia\Model\Map\ConfigTableMap;
use Thelia\Test\IntegrationTestCase;

/**
 * A shop updated without any setting keeps the five rows of the low stock panel.
 *
 * Each case runs the dashboard block read from the shipped 3.5.0 update script.
 */
final class DashboardLowStockLimitMigrationTest extends IntegrationTestCase
{
    private const SCRIPT = '3.5.0.sql';

    private const BLOCK_TITLE = '-- Dashboard low stock limit';

    protected function setUp(): void
    {
        parent::setUp();

        ConfigQuery::create()->filterByName(DashboardStatsProvider::LOW_STOCK_LIMIT_VARIABLE)->delete($this->connection());
        ConfigQuery::resetCache();
    }

    protected function tearDown(): void
    {
        ConfigQuery::resetCache();

        parent::tearDown();
    }

    public function testAShopWithoutTheSettingGetsFiveAndTheDashboardKeepsItsFiveRows(): void
    {
        $this->runBlock();
        ConfigQuery::resetCache();

        self::assertSame('5', $this->stored());
        self::assertSame(5, DashboardStatsProvider::lowStockLimit());
    }

    public function testTheBlockKeepsAValueTheShopAlreadyWroteAndCanBeReplayed(): void
    {
        $this->runBlock();
        $this->connection()->exec(\sprintf("UPDATE `config` SET `value` = '0' WHERE `name` = '%s'", DashboardStatsProvider::LOW_STOCK_LIMIT_VARIABLE));

        $this->runBlock();
        ConfigQuery::resetCache();

        self::assertSame('0', $this->stored(), 'A limit of 0 chosen by the shop is not put back to 5.');
        self::assertSame(0, DashboardStatsProvider::lowStockLimit());
        self::assertSame(1, (int) $this->connection()->query(\sprintf("SELECT COUNT(*) FROM `config` WHERE `name` = '%s'", DashboardStatsProvider::LOW_STOCK_LIMIT_VARIABLE))->fetchColumn());
    }

    private function stored(): ?string
    {
        $value = $this->connection()->query(\sprintf("SELECT `value` FROM `config` WHERE `name` = '%s'", DashboardStatsProvider::LOW_STOCK_LIMIT_VARIABLE))->fetchColumn();

        return false === $value ? null : (string) $value;
    }

    private function runBlock(): void
    {
        $script = (string) file_get_contents(THELIA_SETUP_DIRECTORY.'update'.\DIRECTORY_SEPARATOR.'sql'.\DIRECTORY_SEPARATOR.self::SCRIPT);
        $start = strpos($script, self::BLOCK_TITLE);
        self::assertIsInt($start, 'The update script has no such block: '.self::BLOCK_TITLE);

        $headerEnd = strpos($script, "\n-- ----", $start);
        self::assertIsInt($headerEnd);
        $end = strpos($script, "\n-- ----", $headerEnd + 1);
        $end = false !== $end ? $end : strpos($script, 'SET FOREIGN_KEY_CHECKS = 1', $headerEnd);
        self::assertIsInt($end);

        $executed = 0;

        foreach (explode(";\n", substr($script, $headerEnd + 1, $end - $headerEnd - 1)) as $chunk) {
            $sql = trim(preg_replace('/^\s*--.*$/m', '', $chunk) ?? '');

            if ('' !== $sql) {
                $this->connection()->exec($sql);
                ++$executed;
            }
        }

        self::assertGreaterThan(0, $executed);
    }

    private function connection(): ConnectionInterface
    {
        return Propel::getWriteConnection(ConfigTableMap::DATABASE_NAME);
    }
}
