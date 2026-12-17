<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryGroup;

use ArgumentCountError;
use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Repository\EquipmentRepository;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use Runalyze\Bundle\CoreBundle\Repository\TypeRepository;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class QueryGroupFactory
{
    public function __construct(
        private SportRepository $sports,
        private TypeRepository $types,
        private EquipmentRepository $equipment,
        private TranslatorInterface $translator
    ) {}

    public function create(string $group): QueryGroupInterface
    {
        $prefix = QueryGroups::EQUIPMENT_TYPE . '_';
        if (str_starts_with($group, $prefix)) {
            return new EquipmentType((int) substr($group, strlen($prefix)), $this->equipment);
        }

        return match ($group) {
            QueryGroups::MONTH => new Month($this->translator),
            QueryGroups::YEAR => new Year(),
            QueryGroups::SPORT => new Sport($this->sports),
            QueryGroups::TYPE => new Type($this->types),
            QueryGroups::EQUIPMENT_TYPE => throw new ArgumentCountError('Query group "equipment" requires an equipment type id suffix, e.g. "equipment_1".'),
            default => throw new InvalidArgumentException('Invalid enum "' . $group . '".'),
        };
    }
}
