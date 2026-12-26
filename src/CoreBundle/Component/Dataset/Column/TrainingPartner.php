<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Html\TooltipRenderer;

final class TrainingPartner extends AbstractDatasetColumn
{
    private const int DEFAULT_CUT = 20;

    public function fields(): array
    {
        return ['partner'];
    }

    public function label(): string
    {
        return $this->translator->trans('Training partner');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Partner');
    }

    public function description(): string
    {
        return sprintf(
            $this->translator->trans('Training partner are automatically cut after %u characters.'),
            self::DEFAULT_CUT
        );
    }

    public function stringFor(DatasetContext $context): string
    {
        return TooltipRenderer::shorten(
            $context->activity()
                ->partner()
                ->asString(),
            self::DEFAULT_CUT
        );
    }

    public function cssClass(): string
    {
        return 'small l';
    }
}
