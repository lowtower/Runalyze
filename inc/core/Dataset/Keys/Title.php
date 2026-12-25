<?php

declare(strict_types=1);

/**
 * This file contains class::Title
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;

/**
 * Dataset key: Title
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class Title extends AbstractKey
{
    public const int DEFAULT_CUT = 20;

    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::TITLE;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return 'title';
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Title');
    }

    /**
     * @codeCoverageIgnore
     */
    public function description(): string
    {
        return sprintf(
            $this->translator->trans('Titles are automatically cut after %u characters.'),
            self::DEFAULT_CUT
        );
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        return TooltipRenderer::shorten(
            $context->activity()
                ->title(),
            20
        );
    }

    /**
     * @codeCoverageIgnore
     */
    public function cssClass(): string
    {
        return 'small l';
    }
}
