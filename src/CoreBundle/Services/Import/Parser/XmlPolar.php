<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

use Runalyze\Bundle\CoreBundle\Services\Import\Exception\UnsupportedFileException;
use SimpleXMLElement;

final class XmlPolar extends AbstractMultipleParser implements FileContentAwareParserInterface
{
    use XmlParserTrait;

    public function parse(): void
    {
        $this->checkThatXmlIsValid();

        if (isset($this->Xml->{'calendar-items'}->exercise)) {
            foreach ($this->Xml->{'calendar-items'}->exercise as $exercise) {
                $this->parseSingleExercise($exercise);
            }
        }
    }

    private function parseSingleExercise(SimpleXMLElement $exercise): void
    {
        $activityParser = new XmlPolarExercise($exercise);
        $activityParser->parse();

        $this->Container[] = $activityParser->getActivityDataContainer();
    }

    private function checkThatXmlIsValid(): void
    {
        if (! property_exists($this->Xml, 'calendar-items')) {
            throw new UnsupportedFileException('Given XML object is not from Polar. &lt;calendar-items&gt;-tag could not be located.');
        }
    }
}
