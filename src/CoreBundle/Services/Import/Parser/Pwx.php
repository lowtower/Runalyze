<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

use SimpleXMLElement;

final class Pwx extends AbstractMultipleParser implements FileContentAwareParserInterface
{
    use XmlParserTrait;

    public function parse(): void
    {
        if (isset($this->Xml->workout)) {
            foreach ($this->Xml->workout as $workout) {
                $this->parseSingleWorkout($workout);
            }
        }
    }

    private function parseSingleWorkout(SimpleXMLElement $workout): void
    {
        $activityParser = new PwxWorkout($workout);
        $activityParser->parse();

        $this->Container[] = $activityParser->getActivityDataContainer();
    }
}
