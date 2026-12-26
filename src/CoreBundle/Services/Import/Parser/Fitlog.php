<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\UnsupportedFileException;
use SimpleXMLElement;

final class Fitlog extends AbstractMultipleParser implements FileContentAwareParserInterface, LoggerAwareInterface
{
    use XmlParserTrait;

    private LoggerInterface $logger;

    public function __construct()
    {
        $this->logger = new NullLogger();
    }

    public function setLogger(LoggerInterface $logger): void
    {
        $this->logger = $logger;
    }

    public function parse(): void
    {
        $this->checkThatXmlIsValid();

        if (isset($this->Xml->AthleteLog->Activity)) {
            foreach ($this->Xml->AthleteLog->Activity as $activity) {
                try {
                    $this->parseSingleActivity($activity);
                } catch (UnsupportedFileException $e) {
                    $this->logger->warning("Couldn't parse one of the fitlog activities: " . $e->getMessage());
                }
            }
        }
    }

    private function parseSingleActivity(SimpleXMLElement $activity): void
    {
        $activityParser = new FitlogActivity($activity);
        $activityParser->parse();

        $this->Container[] = $activityParser->getActivityDataContainer();
    }

    private function checkThatXmlIsValid(): void
    {
        if (! property_exists($this->Xml, 'AthleteLog') || ! property_exists($this->Xml->AthleteLog, 'Activity')) {
            throw new UnsupportedFileException('Given XML object is not from SportTracks. &lt;AthleteLog&gt;-tag or &lt;Activity&gt;-tag could not be located.');
        }
    }
}
