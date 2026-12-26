<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\CellTemplate;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class SharedLink extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['is_public'];
    }

    public function label(): string
    {
        return $this->translator->trans('Public link');
    }

    public function shortLabel(): string
    {
        return '';
    }

    public function description(): string
    {
        return $this->translator->trans(
            'You can decide for each activity whether it is visible for '
            . 'everybody or not. If it is public a linked icon is shown.'
        );
    }

    public function contentFor(DatasetContext $context): string|CellTemplate
    {
        $url = $context->publicActivityUrl();

        return $url !== null ? new CellTemplate('dataset/column/shared_link.html.twig', [
            'url' => $url,
        ]) : '';
    }

    public function exampleFor(DatasetContext $context): string|CellTemplate
    {
        return $context->activity()->isPublic() ? new CellTemplate('dataset/column/shared_link.html.twig', [
            'url' => null,
        ]) : '';
    }
}
