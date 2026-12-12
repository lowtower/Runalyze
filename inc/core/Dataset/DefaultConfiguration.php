<?php

declare(strict_types=1);

namespace Runalyze\Dataset;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfiguration;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Compatibility adapter for consumers of the default configuration.
 */
class DefaultConfiguration extends Configuration
{
    public function __construct(?TranslatorInterface $translator = null)
    {
        DatasetConfiguration::__construct(self::defaultData($translator ?? TranslatorRegistry::translator()));
    }

    public function isDefault(): bool
    {
        return true;
    }
}
