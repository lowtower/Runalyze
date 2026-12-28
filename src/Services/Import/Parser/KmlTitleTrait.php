<?php

declare(strict_types=1);

namespace App\Services\Import\Parser;

trait KmlTitleTrait
{
    /**
     * Only the name of the outermost element describes the activity. Names of inner elements are often labels like "Start" or "track".
     */
    private function parseTitle(): void
    {
        $names = $this->Xml->xpath('/*/*/*[local-name()="name"]') ?: [];

        $this->Container->Metadata->setDescription((string) ($names[0] ?? ''));
    }
}
