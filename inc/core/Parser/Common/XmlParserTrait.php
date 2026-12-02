<?php

namespace Runalyze\Parser\Common;

use Runalyze\Import\Exception\UnsupportedFileException;
use SimpleXMLElement;

trait XmlParserTrait
{
    protected SimpleXMLElement $Xml;

    public function setXml(SimpleXMLElement $xml): void
    {
        $this->Xml = $xml;
    }

    /**
     * @throws UnsupportedFileException
     */
    public function setFileContent(string $content): void
    {
        $content = $this->removeBomFromFileContent($content);
        $this->assertSupportedXml($content);

        $previousErrorMode = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $xml = simplexml_load_string($this->correctXmlNamespace($content), null, LIBXML_NONET);

            if ($xml === false) {
                $error = libxml_get_last_error();

                throw new UnsupportedFileException($error === false ? 'Invalid XML document.' : trim($error->message));
            }

            $this->Xml = $xml;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }
    }

    /**
     * @throws UnsupportedFileException
     */
    protected function assertSupportedXml(string $content): void
    {
        // Only ASCII-compatible encodings are supported by the byte-level
        // declaration check and the legacy namespace normalization.
        if (str_contains($content, "\0")) {
            throw new UnsupportedFileException('Unsupported XML encoding.');
        }

        if (preg_match('/\A<\?xml\s+[^?]*\bencoding\s*=\s*(["\x27])([^"\x27]+)\1/i', $content, $matches)
            && ! in_array(strtoupper($matches[2]), ['UTF-8', 'US-ASCII', 'ASCII', 'ISO-8859-1', 'WINDOWS-1252'], true)
        ) {
            throw new UnsupportedFileException('Unsupported XML encoding.');
        }

        // Activity files do not require document type or entity declarations.
        if (str_contains($content, '<!DOCTYPE') || str_contains($content, '<!ENTITY')) {
            throw new UnsupportedFileException('XML document type and entity declarations are not supported.');
        }
    }

    protected function correctXmlNamespace(string $content): string
    {
        return str_replace('xmlns=', 'ns=', $content);
    }

    /**
     * @throws UnsupportedFileException
     */
    protected function removeBomFromFileContent(string $content): string
    {
        if (str_contains($content, "\0")) {
            throw new UnsupportedFileException('Unsupported XML encoding.');
        }

        $start = strpos($content, '<');

        if ($start === false) {
            throw new UnsupportedFileException('Invalid XML document.');
        }

        return substr($content, $start);
    }
}
