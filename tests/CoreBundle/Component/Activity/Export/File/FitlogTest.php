<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Export\File;

use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Export\File\Fitlog;
use Runalyze\Tests\Fake\FakeContext;
use Runalyze\Tests\Fake\FakeTranslator;
use SimpleXMLElement;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class FitlogTest extends TestCase
{
    public function testFileCreationForEmptyContext(): void
    {
        $Exporter = new Fitlog(FakeContext::emptyContext(), new FakeTranslator());
        $Exporter->createFileWithoutDirectDownload();

        $content = $Exporter->fileContent();

        $this->assertNotSame('', $content);
        $this->assertStringContainsString('<FitnessWorkbook', $content);

        new SimpleXMLElement($content);

        // emptyContext() does not have Trackdata -> setTrack() returns early, no <Track>
        $this->assertStringNotContainsString('<Track', $content);
    }

    public function testFileCreationForIndoorActivity(): void
    {
        $Exporter = new Fitlog(FakeContext::indoorContext(), new FakeTranslator());
        $Exporter->createFileWithoutDirectDownload();

        $content = $Exporter->fileContent();

        $this->assertNotSame('', $content);
        $this->assertStringContainsString('<FitnessWorkbook', $content);
        $this->assertStringContainsString('<Track', $content);
        $this->assertStringContainsString('hr="', $content);

        // indoorContext() does not have route/position -> no lat/lon/ele attributes
        $this->assertStringNotContainsString('lat="', $content);
        $this->assertStringNotContainsString('lon="', $content);
        $this->assertStringNotContainsString('ele="', $content);
    }

    public function testFileCreationForOutdoorActivity(): void
    {
        $Exporter = new Fitlog(FakeContext::outdoorContext(), new FakeTranslator());
        $Exporter->createFileWithoutDirectDownload();

        $content = $Exporter->fileContent();

        $this->assertNotSame('', $content);
        $this->assertStringContainsString('<FitnessWorkbook', $content);
        $this->assertStringContainsString('<Track', $content);
        $this->assertStringContainsString('hr="', $content);
        $this->assertStringContainsString('lat="', $content);
        $this->assertStringContainsString('lon="', $content);
        $this->assertStringContainsString('ele="', $content);
    }

    public function testMissingValuesAreOmittedInsteadOfExportedAsEmptyAttributes(): void
    {
        $context = FakeContext::outdoorContext();
        $context->trackdata()->set(TrackSeries::HEARTRATE, [120, null, 140, 140, 150, 160]);
        $context->route()->set(RouteSeries::ELEVATIONS_ORIGINAL, [0, 105, null, 120, 115, 100]);

        $exporter = new Fitlog($context, new FakeTranslator());
        $exporter->createFileWithoutDirectDownload();

        $xml = new SimpleXMLElement($exporter->fileContent());

        $this->assertSame(['0', '105', '120', '115', '100'], array_map(strval(...), $xml->xpath('//@ele') ?: []));
        $this->assertSame(['120', '140', '140', '150', '160'], array_map(strval(...), $xml->xpath('//@hr') ?: []));
    }
}
