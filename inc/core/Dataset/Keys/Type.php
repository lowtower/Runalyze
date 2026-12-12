<?php

declare(strict_types=1);

/**
 * This file contains class::Type
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

/**
 * Dataset key: Type
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class Type extends AbstractKey
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::TYPE;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return 'typeid';
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Activity type');
    }

    /**
     * @codeCoverageIgnore
     */
    public function shortLabel(): string
    {
        return $this->translator->trans('Type');
    }

    /**
     * @codeCoverageIgnore
     */
    public function description(): string
    {
        return $this->translator->trans(
            'The activity type is shown with its abbreviation. '
            . 'It is bold if the type is marked as quality session.'
        );
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        if ($context->hasType()) {
            if ($context->type()->isQualitySession()) {
                return '<strong>' . $context->type()->abbreviation() . '</strong>';
            }

            return $context->type()
                ->abbreviation();
        }

        return '';
    }
}
