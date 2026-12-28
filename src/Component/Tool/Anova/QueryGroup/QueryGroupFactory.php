<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryGroup;

use App\Repository\EquipmentRepository;
use App\Repository\SportRepository;
use App\Repository\TypeRepository;
use ArgumentCountError;
use InvalidArgumentException;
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
