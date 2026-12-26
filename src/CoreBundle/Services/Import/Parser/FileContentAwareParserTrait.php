<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

trait FileContentAwareParserTrait
{
    protected string $FileContent;

    public function setFileContent(string $content): void
    {
        $this->FileContent = $content;
    }
}
