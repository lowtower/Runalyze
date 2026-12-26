<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\CellTemplate;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class OpenTab extends AbstractDatasetColumn
{
    public function label(): string
    {
        return $this->translator->trans('Open new tab');
    }

    public function shortLabel(): string
    {
        return '';
    }

    public function hasPrivacyOption(): bool
    {
        return false;
    }

    public function description(): string
    {
        return $this->translator->trans(
            'Open the activity in a new browser tab/window'
        );
    }

    public function contentFor(DatasetContext $context): string|CellTemplate
    {
        $id = $context->activity()
            ->id();

        return $id > 0 ? new CellTemplate('dataset/column/open_tab.html.twig', [
            'activity_id' => $id,
        ]) : '';
    }

    public function exampleFor(DatasetContext $context): CellTemplate
    {
        return new CellTemplate('dataset/column/open_tab.html.twig', [
            'activity_id' => null,
        ]);
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
