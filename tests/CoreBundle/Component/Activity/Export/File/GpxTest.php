<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Export\File;

use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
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

    public function testMissingValuesAreOmittedInsteadOfExportedAsEmptyElements(): void
    {
        $context = FakeContext::outdoorContext();
        $context->trackdata()->set(TrackSeries::HEARTRATE, [120, null, 140, 140, 150, 160]);
        $context->route()->set(RouteSeries::ELEVATIONS_ORIGINAL, [0, 105, null, 120, 115, 100]);

        $exporter = new Gpx($context, new FakeTranslator());
        $exporter->createFileWithoutDirectDownload();

        $xml = new SimpleXMLElement($exporter->fileContent());

        $this->assertSame(['0', '105', '120', '115', '100'], array_map(strval(...), $xml->xpath('//*[local-name()="ele"]') ?: []));
        $this->assertSame(['120', '140', '140', '150', '160'], array_map(strval(...), $xml->xpath('//*[local-name()="hr"]') ?: []));
    }

    public function testElevationPrecedesTimeAsRequiredByTheSchema(): void
    {
        $exporter = new Gpx(FakeContext::outdoorContext(), new FakeTranslator());
        $exporter->createFileWithoutDirectDownload();

        $elements = new SimpleXMLElement($exporter->fileContent())->xpath('(//*[local-name()="trkpt"])[1]/*') ?: [];

        $this->assertSame(['ele', 'time', 'extensions'], array_map(static fn (SimpleXMLElement $element): string => $element->getName(), $elements));
    }
}
