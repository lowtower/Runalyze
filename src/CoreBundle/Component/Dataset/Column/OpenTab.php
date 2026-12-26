<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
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

    public function stringFor(DatasetContext $context): string
    {
        $id = $context->activity()
            ->id();
        if ($id > 0) {
            return '<a href="/dashboard?id=' . $id . '#statistics-scrolltag" target="_blank" data-runalyze-stop-propagation>' . $this->getCodeForIcon() . '</a>';
        }

        return '';
    }

    public function stringForExample(DatasetContext $context): string
    {
        return '<span class="link">' . $this->getCodeForIcon() . '</span>';
    }

    private function getCodeForIcon(): string
    {
        return '<i class="fa far fa-fw fa-external-link-alt" style="font-weight: 900;"></i>';
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
