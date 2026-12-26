<?php

namespace Runalyze\Parser\Activity\FileType;

use Runalyze\Bundle\CoreBundle\Services\Import\Data\ActivityDataContainer;
use Runalyze\Parser\Activity\Common\AbstractMultipleParser;
use Runalyze\Parser\Common\FileContentAwareParserInterface;
use Runalyze\Parser\Common\XmlParserTrait;
use SimpleXMLElement;

class Gpx extends AbstractMultipleParser implements FileContentAwareParserInterface
{
    use XmlParserTrait;

    public function parse(): void
    {
        if (isset($this->Xml->trk)) {
            foreach ($this->Xml->trk as $track) {
                $this->Container[] = $this->parseSingleTrack($track);
            }
        }
    }

    protected function parseSingleTrack(SimpleXMLElement $track): ActivityDataContainer
    {
        $parser = new GpxTrack($track);
        $parser->setLogger($this->logger);

        if (isset($this->Xml['creator']) && $this->Xml['creator'] == 'GPS Master') {
            $parser->lookForPauses();
        }

        if (isset($this->Xml->extensions)) {
            $parser->setExtensionXML($this->Xml->extensions);
        }

        if (isset($this->Xml->metadata)) {
            $parser->parseMetadata($this->Xml->metadata);
        }

        $parser->parse();

        return $parser->getActivityDataContainer();
    }
}
