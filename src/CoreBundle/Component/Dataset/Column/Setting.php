<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\CellTemplate;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class Setting extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['is_public'];
    }

    public function label(): string
    {
        return $this->translator->trans('Setting');
    }

    public function shortLabel(): string
    {
        return '';
    }

    public function hasPrivacyOption(): bool
    {
        return false;
    }

    public function contentFor(DatasetContext $context): string|CellTemplate
    {
        if (! $context->isShared() && $context->activity()->id() > 0) {
            return $this->menu($context, Tools::templateData($context));
        }

        return '';
    }

    public function exampleFor(DatasetContext $context): CellTemplate
    {
        return $this->menu($context, Tools::templateDataForExample());
    }

    /**
     * @param array<string, mixed> $tools
     */
    private function menu(DatasetContext $context, array $tools): CellTemplate
    {
        return new CellTemplate('dataset/column/setting.html.twig', [
            'activity_id' => $tools['activity_id'],
            'is_public' => $context->activity()
                ->isPublic(),
            'public_url' => $context->publicActivityUrl(),
            'tools' => $tools,
        ]);
    }

    public function cssClass(): string
    {
        return 'small l';
    }
}
