<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Export\File;

use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\File\AbstractFileExporter;
use Runalyze\Bundle\CoreBundle\Component\Date\LocalTime;
use Runalyze\Tests\Fake\FakeContext;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Component\HttpFoundation\Response;

final class ConcreteFileExporterForTest extends AbstractFileExporter
{
    public function extension(): string
    {
        return 'txt';
    }

    protected function createFile(): void
    {
        $this->FileContent = 'fixed test file content';
    }

    public function enum(): int
    {
        return 0;
    }

    public function isPossible(): bool
    {
        return true;
    }

    protected function mimeType(): string
    {
        return 'text/plain';
    }
}

#[\PHPUnit\Framework\Attributes\Group('default')]
final class AbstractFileExporterTest extends TestCase
{
    private function createExporter(): ConcreteFileExporterForTest
    {
        return new ConcreteFileExporterForTest(FakeContext::emptyContext(), new FakeTranslator());
    }

    public function testToResponseReturnsASymfonyResponseWithTheFileContentAsBody(): void
    {
        $exporter = $this->createExporter();

        $response = $exporter->toResponse();

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        $this->assertSame('fixed test file content', $response->getContent());
    }

    public function testToResponseSetsTheContentTypeHeaderFromMimeType(): void
    {
        $exporter = $this->createExporter();

        $response = $exporter->toResponse();

        $this->assertStringStartsWith('text/plain', (string) $response->headers->get('Content-Type'));
    }

    public function testToResponseSetsAnAttachmentContentDispositionWithTheFilename(): void
    {
        $exporter = $this->createExporter();

        $response = $exporter->toResponse();

        $contentDisposition = $response->headers->get('Content-Disposition');
        $this->assertNotNull($contentDisposition);
        $this->assertStringStartsWith('attachment', $contentDisposition);
        $this->assertStringContainsString($exporter->filename(), $contentDisposition);
    }

    public function testToResponseCallsCreateFileExactlyOnce(): void
    {
        $exporter = new class(FakeContext::emptyContext(), new FakeTranslator()) extends AbstractFileExporter {
            public int $CreateFileCallCount = 0;

            public function extension(): string
            {
                return 'txt';
            }

            protected function createFile(): void
            {
                ++$this->CreateFileCallCount;
                $this->FileContent = 'content';
            }

            public function enum(): int
            {
                return 0;
            }

            public function isPossible(): bool
            {
                return true;
            }

            protected function mimeType(): string
            {
                return 'text/plain';
            }
        };

        $exporter->toResponse();

        $this->assertSame(1, $exporter->CreateFileCallCount);
    }

    public function testFilenameUsesTheAccountFromTheActivityContext(): void
    {
        $context = $this->createStub(ActivityPresentationContext::class);
        $context->method('accountId')->willReturn(73);
        $context->method('activity')->willReturn(new ActivityDetails([
            'id' => 5,
            ActivityDetails::TIMESTAMP => LocalTime::fromString('2025-02-10 12:34:00')->getTimestamp(),
        ], new FakeTranslator()));

        $exporter = new ConcreteFileExporterForTest($context, new FakeTranslator());

        $this->assertSame('73-Activity_2025-02-10_12-34_5.txt', $exporter->filename());
    }

    public function testFileContentReturnsEmptyStringBeforeCreateFileWasCalled(): void
    {
        $exporter = $this->createExporter();

        $this->assertSame('', $exporter->fileContent());
    }

    public function testCreateFileWithoutDirectDownloadPopulatesFileContent(): void
    {
        $exporter = $this->createExporter();

        $exporter->createFileWithoutDirectDownload();

        $this->assertSame('fixed test file content', $exporter->fileContent());
    }
}
