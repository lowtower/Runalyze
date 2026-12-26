<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

use Runalyze\Bundle\CoreBundle\Services\Import\Exception\UnsupportedFileException;

final class Sml extends XmlSuunto
{
    public function setFileContent(string $content): void
    {
        $this->setFileContentInTrait($content);
    }

    public function parse(): void
    {
        if (! property_exists($this->Xml, 'DeviceLog')) {
            throw new UnsupportedFileException('Given XML object is not from Suunto. &lt;DeviceLog&gt;--tag could not be located.');
        }

        $this->Xml = $this->Xml->DeviceLog;

        parent::parse();
    }

    protected function setHeader(): void
    {
        $this->Header = $this->Xml->Header;
    }
}
