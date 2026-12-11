<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import;

use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Runalyze\Bundle\CoreBundle\Services\Import\FileImporter;
use Runalyze\Parser\Activity\Converter\FitConverter;
use Runalyze\Parser\Activity\Converter\TtbinConverter;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

final class FileImporterTest extends \PHPUnit\Framework\TestCase
{
    protected FileImporter $Importer;

    private ?TranslatorInterface $previousTranslator = null;

    protected function setUp(): void
    {
        $this->previousTranslator = TranslatorRegistry::has() ? TranslatorRegistry::translator() : null;
        TranslatorRegistry::reset();

        $this->Importer = new FileImporter(
            new FitConverter(PERL_PATH, TESTS_ROOT . '/../call/perl/fittorunalyze.pl'),
            new TtbinConverter(''),
            new FakeTranslator()
        );
        $this->Importer->disableFileDeletion();
    }

    protected function tearDown(): void
    {
        TranslatorRegistry::reset();

        if ($this->previousTranslator instanceof TranslatorInterface) {
            TranslatorRegistry::set($this->previousTranslator);
        }

        parent::tearDown();
    }

    protected function setLoggerToImporter(): TestHandler
    {
        $handler = new TestHandler();

        $this->Importer->setLogger(new Logger('test', [$handler]));

        return $handler;
    }

    public function testSupportedFileExtensions(): void
    {
        $this->assertContains('zip', $this->Importer->getSupportedFileExtensions());
    }

    public function testThatSingleFailedImportIsLogged(): void
    {
        $handler = $this->setLoggerToImporter();
        $results = $this->Importer->importSingleFile('idontexist.foo');

        $this->assertCount(1, $results);
        $this->assertSame(0, $results->getTotalNumberOfActivities());
        $this->assertTrue($results[0]->isFailed());

        $this->assertTrue($handler->hasErrorThatContains('idontexist.foo'));
    }

    public function testMultipleNonExistingFiles(): void
    {
        $handler = $this->setLoggerToImporter();
        $results = $this->Importer->importFiles([
            'none.fit',
            'foobar.zip',
            'test.csv',
        ]);

        $this->assertCount(3, $results);
        $this->assertSame(0, $results->getTotalNumberOfActivities());
        $this->assertTrue($results[0]->isFailed());
        $this->assertTrue($results[1]->isFailed());
        $this->assertTrue($results[2]->isFailed());

        $this->assertTrue($handler->hasErrorThatContains('none.fit'));
        $this->assertTrue($handler->hasErrorThatContains('foobar.zip'));
        $this->assertTrue($handler->hasErrorThatContains('test.csv'));
    }

    public function testMergingHrmAndGpx(): void
    {
        $results = $this->Importer->importFiles([
            TESTS_ROOT . '/testfiles/hrm/12010401.gpx',
            TESTS_ROOT . '/testfiles/hrm/12010401.hrm',
        ]);

        $this->assertCount(1, $results);
        $this->assertSame(1, $results->getTotalNumberOfActivities());

        $container = $results[0]->getContainer(0);

        $this->assertNotEmpty($container->ContinuousData->Latitude);
        $this->assertNotEmpty($container->ContinuousData->Longitude);
        $this->assertNotEmpty($container->ContinuousData->HeartRate);
        $this->assertNotEmpty($container->ContinuousData->Time);
        $this->assertFalse(TranslatorRegistry::has());
    }

    #[\PHPUnit\Framework\Attributes\Group('import')]
    public function testImportsAllFitSessionsWithoutRegisteredTranslator(): void
    {
        $path = sys_get_temp_dir() . '/runalyze_import_' . uniqid('', true) . '.fit';
        copy(TESTS_ROOT . '/testfiles/fit/Multisession.fit', $path);

        try {
            $results = $this->Importer->importSingleFile($path);

            $this->assertCount(1, $results);
            $this->assertFalse($results[0]->isFailed());
            $this->assertSame(2, $results->getTotalNumberOfActivities());
            $this->assertEqualsWithDelta(4.111, $results[0]->getContainer(0)->ActivityData->Distance, 0.001);
            $this->assertEqualsWithDelta(3.746, $results[0]->getContainer(1)->ActivityData->Distance, 0.001);
            $this->assertFalse(TranslatorRegistry::has());
        } finally {
            unlink($path);
            if (is_file($path . 'temp')) {
                unlink($path . 'temp');
            }
        }
    }
}
