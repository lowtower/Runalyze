<?php

declare(strict_types=1);

/**
 * This file contains class::TrainingPartner
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;

/**
 * Dataset key: TrainingPartner
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class TrainingPartner extends AbstractKey
{
    public const int DEFAULT_CUT = 20;

    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::TRAININGPARTNER;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return 'partner';
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Training partner');
    }

    /**
     * @codeCoverageIgnore
     */
    public function shortLabel(): string
    {
        return $this->translator->trans('Partner');
    }

    /**
     * @codeCoverageIgnore
     */
    public function description(): string
    {
        return sprintf(
            $this->translator->trans('Training partner are automatically cut after %u characters.'),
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
                ->partner()
                ->asString(),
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
