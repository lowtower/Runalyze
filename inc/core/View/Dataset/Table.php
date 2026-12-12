<?php

declare(strict_types=1);

namespace Runalyze\View\Dataset;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfiguration;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetTable;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

class Table extends DatasetTable
{
    public function __construct(DatasetConfiguration $configuration, ?TranslatorInterface $translator = null)
    {
        parent::__construct($configuration, $translator ?? TranslatorRegistry::translator());
    }
}
