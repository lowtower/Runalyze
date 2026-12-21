<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityContextAdapter;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityImportStatus;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Repository\ConfRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Repository\UserRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityBulkImporter;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityContextAdapterFactory;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityDataContainerFilter;
use Runalyze\Bundle\CoreBundle\Services\Import\ActivityDataContainerToActivityContextConverter;
use Runalyze\Bundle\CoreBundle\Services\Import\FileImporter;
use Runalyze\Bundle\CoreBundle\Services\Import\FileImportResult;
use Runalyze\Bundle\CoreBundle\Services\Import\FileImportResultCollection;
use Runalyze\Import\Exception\ParserException;
use Runalyze\Parser\Activity\Common\Data\ActivityDataContainer;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class ActivityBulkImporterTest extends TestCase
{
    /**
     * @return iterable<string, array{int, bool, ActivityImportStatus}>
     */
    public static function sessionCases(): iterable
    {
        yield 'duplicate first' => [0, false, ActivityImportStatus::Duplicate];
        yield 'duplicate in the middle' => [1, false, ActivityImportStatus::Duplicate];
        yield 'invalid session in the middle' => [1, true, ActivityImportStatus::Failed];
    }

    #[DataProvider('sessionCases')]
    public function testValidSessionsSurvivePartialImports(int $index, bool $invalid, ActivityImportStatus $expected): void
    {
        $account = new Account(1_700_000_000)->setUsername('runner');
        $sessions = [new ActivityDataContainer(), new ActivityDataContainer(), new ActivityDataContainer()];
        $files = $this->createStub(FileImporter::class);
        $files->method('importFiles')->willReturn(new FileImportResultCollection([
            new FileImportResult($sessions, 'sessions.fit', 'archive.zip'),
            new FileImportResult([new ActivityDataContainer()], 'extra.gpx', 'archive.zip'),
        ]));
        $filter = $this->createStub(ActivityDataContainerFilter::class);
        if ($invalid) {
            $filter->method('filter')->willReturnCallback(static function (ActivityDataContainer $session) use ($sessions, $index): void {
                if ($session === $sessions[$index]) {
                    throw new ParserException('Invalid session');
                }
            });
        }

        $configuration = $this->createMock(ConfigurationManager::class);
        $configuration->expects($this->once())->method('getList')->with($account)
            ->willReturn(new RunalyzeConfigurationList(new FakeTranslator()));
        $sport = $this->createConfiguredStub(Sport::class, [
            'getId' => 1,
        ]);
        $converter = $this->createStub(ActivityDataContainerToActivityContextConverter::class);
        $converter->method('getActivityFor')->willReturnCallback(static fn (): Training => new Training()
            ->setAccount($account)->setSport($sport)->setTime(1_700_000_000));
        $adapters = $this->createStub(ActivityContextAdapterFactory::class);
        $adapter = $this->createStub(ActivityContextAdapter::class);
        $adapter->method('isPossibleDuplicate')->willReturn(! $invalid && $index === 0, ! $invalid && $index === 1, false, false);
        $adapters->method('getAdapterFor')->willReturn($adapter);

        $training = $this->createMock(TrainingRepository::class);
        $training->expects($this->exactly(3))->method('save')->willReturn(1);
        $importer = new ActivityBulkImporter(
            $training,
            $this->createStub(ConfRepository::class),
            $this->createStub(UserRepository::class),
            $files,
            $filter,
            $converter,
            $adapters,
            $configuration
        );

        $report = $importer->import($account, ['archive.zip'], 'Running');
        $this->assertSame('Running', $sessions[2]->Metadata->getSportName());
        $this->assertSame($expected, $report->statusFor('archive.zip'));
        $this->assertSame(ActivityImportStatus::Failed, $report->statusFor('empty.zip'));
    }
}
