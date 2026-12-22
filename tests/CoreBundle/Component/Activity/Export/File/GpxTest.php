<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Export\File;

use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\File\Gpx;
use Runalyze\Tests\Fake\FakeContext;
use Runalyze\Tests\Fake\FakeTranslator;
use SimpleXMLElement;
use Symfony\Component\HttpFoundation\Response;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class GpxTest extends TestCase
{
    public function testFileCreationForOutdoorActivity(): void
    {
        $Exporter = new Gpx(FakeContext::outdoorContext(), new FakeTranslator());
        $Exporter->createFileWithoutDirectDownload();

        $content = $Exporter->fileContent();

        $this->assertNotSame('', $content);
        $this->assertStringContainsString('<gpx', $content);
        $this->assertStringContainsString('<trkpt', $content);

        $this->assertSame('gpx', new SimpleXMLElement($content)->getName());
    }

    public function testToResponseReturnsTheSameContentAsCreateFileWithoutDirectDownload(): void
    {
        $Exporter = new Gpx(FakeContext::outdoorContext(), new FakeTranslator());

        $response = $Exporter->toResponse();

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        $this->assertStringContainsString('<gpx', (string) $response->getContent());
        $this->assertStringContainsString('<trkpt', (string) $response->getContent());
        $this->assertSame('application/gpx+xml', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('.gpx', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('attachment', (string) $response->headers->get('Content-Disposition'));
    }

    public function testIsPossibleIsTrueForAnOutdoorActivityWithPositionData(): void
    {
        $Exporter = new Gpx(FakeContext::outdoorContext(), new FakeTranslator());

        $this->assertTrue($Exporter->isPossible());
    }
}
