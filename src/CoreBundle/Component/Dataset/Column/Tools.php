<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\CellTemplate;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class Tools extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['elevation', 'splits'];
    }

    public function label(): string
    {
        return $this->translator->trans('Tools');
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
            return new CellTemplate('dataset/column/tools.html.twig', self::templateData($context));
        }

        return '';
    }

    public function exampleFor(DatasetContext $context): CellTemplate
    {
        return new CellTemplate('dataset/column/tools.html.twig', self::templateDataForExample());
    }

    /**
     * @return array{activity_id: int|null, has_splits: bool, has_elevation: bool}
     */
    public static function templateData(DatasetContext $context): array
    {
        $activity = $context->activity();

        return [
            'activity_id' => $activity->id(),
            'has_splits' => ! $activity->splits()
                ->isEmpty(),
            'has_elevation' => $activity->elevation() > 0,
        ];
    }

    /**
     * The example has all entries, but no links.
     *
     * @return array{activity_id: null, has_splits: true, has_elevation: true}
     */
    public static function templateDataForExample(): array
    {
        return [
            'activity_id' => null,
            'has_splits' => true,
            'has_elevation' => true,
        ];
    }

    public function cssClass(): string
    {
        return 'small l';
    }
}
