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

namespace BackOfficeDefaultTwigBundle\Tests\Query;

use BackOfficeDefaultTwigBundle\Repository\DataTransferRepository;
use BackOfficeDefaultTwigBundle\Tests\Support\QueryCounter;
use Thelia\Model\ExportI18nQuery;
use Thelia\Model\ExportJob;
use Thelia\Model\ExportQuery;
use Thelia\Model\ImportI18nQuery;
use Thelia\Model\ImportJob;
use Thelia\Model\ImportQuery;
use Thelia\Test\IntegrationTestCase;

/**
 * The background jobs screen lists the last exports and imports with their title:
 * a fixed number of queries, whatever the number of jobs.
 */
final class RecentDataTransferJobsTest extends IntegrationTestCase
{
    public function testTheLastJobsAreListedWithTheirTitleInAFixedNumberOfQueries(): void
    {
        $exports = ExportQuery::create()->limit(5)->find();
        $imports = ImportQuery::create()->limit(2)->find();
        self::assertGreaterThanOrEqual(2, \count($exports));
        self::assertGreaterThanOrEqual(2, \count($imports));

        for ($i = 0; $i < 10; ++$i) {
            (new ExportJob())->setExportId($exports[$i % \count($exports)]->getId())->setStatus('done')->setSerializer('thelia.csv')->save($this->getPropelConnection());
            (new ImportJob())->setImportId($imports[$i % \count($imports)]->getId())->setStatus('done')->setFilePath('/nowhere.csv')->setFileName('stock.csv')->save($this->getPropelConnection());
        }

        $repository = $this->getService(DataTransferRepository::class);
        $titles = [];

        $queries = QueryCounter::count(static function () use ($repository, &$titles): void {
            foreach ($repository->findRecentExportJobs(20, everyAuthor: true) as $job) {
                $titles[] = $job->getExport()->getTitle();
            }

            foreach ($repository->findRecentImportJobs(20, everyAuthor: true) as $job) {
                $titles[] = $job->getImport()->getTitle();
            }
        });

        self::assertGreaterThanOrEqual(20, \count($titles));
        self::assertNotContains('', array_map('strval', $titles));
        self::assertLessThanOrEqual(4, $queries, 'For each list, its default language, then the list with its titles.');
    }

    public function testTheTitlesAreReadInTheEditLanguageWithTheDefaultLanguageWhenMissing(): void
    {
        $repository = $this->getService(DataTransferRepository::class);
        $connection = $this->getPropelConnection();
        $defaultLocale = $repository->defaultLocale();
        $editLocale = 'fr_FR' === $defaultLocale ? 'en_US' : 'fr_FR';

        [$translated, $untranslated] = ExportQuery::create()->limit(2)->find()->getData();
        [$translatedImport, $untranslatedImport] = ImportQuery::create()->limit(2)->find()->getData();

        ExportI18nQuery::create()->filterById([$translated->getId(), $untranslated->getId()])->filterByLocale($editLocale)->delete($connection);
        ImportI18nQuery::create()->filterById([$translatedImport->getId(), $untranslatedImport->getId()])->filterByLocale($editLocale)->delete($connection);
        $translated->setLocale($editLocale)->setTitle('Titre export édité')->save($connection);
        $translatedImport->setLocale($editLocale)->setTitle('Titre import édité')->save($connection);

        $exportJobs = [];
        $importJobs = [];
        foreach ([$translated, $untranslated] as $export) {
            $exportJobs[$export->getId()] = (new ExportJob())->setExportId($export->getId())->setStatus('done')->setSerializer('thelia.csv');
            $exportJobs[$export->getId()]->save($connection);
        }
        foreach ([$translatedImport, $untranslatedImport] as $import) {
            $importJobs[$import->getId()] = (new ImportJob())->setImportId($import->getId())->setStatus('done')->setFilePath('/nowhere.csv')->setFileName('stock.csv');
            $importJobs[$import->getId()]->save($connection);
        }

        $exportTitles = [];
        foreach ($repository->findRecentExportJobs(20, everyAuthor: true, locale: $editLocale) as $job) {
            $exportTitles[$job->getExportId()] = $job->getExport()->getTitle();
        }
        $importTitles = [];
        foreach ($repository->findRecentImportJobs(20, everyAuthor: true, locale: $editLocale) as $job) {
            $importTitles[$job->getImportId()] = $job->getImport()->getTitle();
        }

        self::assertSame('Titre export édité', $exportTitles[$translated->getId()], 'A job whose export has a title in the edit language shows it.');
        self::assertSame('Titre import édité', $importTitles[$translatedImport->getId()]);

        $untranslated->setLocale($defaultLocale);
        $untranslatedImport->setLocale($defaultLocale);
        self::assertNotSame('', (string) $untranslated->getTitle());
        self::assertSame($untranslated->getTitle(), $exportTitles[$untranslated->getId()], 'A job whose export has no title in the edit language shows the default language one.');
        self::assertSame($untranslatedImport->getTitle(), $importTitles[$untranslatedImport->getId()]);
    }
}
