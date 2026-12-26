<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

use Runalyze\Bundle\CoreBundle\Services\Import\Exception\UnsupportedFileException;
use SimpleXMLElement;

final class Logbook extends AbstractMultipleParser implements FileContentAwareParserInterface
{
    use XmlParserTrait;

    public function parse(): void
    {
        $this->checkThatXmlIsValid();

        if (isset($this->Xml->Activities->Activity)) {
            foreach ($this->Xml->Activities->Activity as $activity) {
                $this->parseSingleActivity($activity);
            }
        }
    }

    private function parseSingleActivity(SimpleXMLElement $activity): void
    {
        $activityParser = new LogbookActivity($activity);
        $activityParser->parse();

        $this->Container[] = $activityParser->getActivityDataContainer();
    }

    private function checkThatXmlIsValid(): void
    {
        if (! property_exists($this->Xml, 'Activities')) {
            throw new UnsupportedFileException('Given XML object is not from SportTracks. &lt;Activities&gt;-tag could not be located.');
        }
    }
}
