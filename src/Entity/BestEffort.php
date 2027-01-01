<?php

declare(strict_types=1);

namespace App\Entity;

use App\Component\Activity\BestEffort\BestEffortType;
use App\Component\Activity\BestEffort\BestEffortUpdater;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Best effort of an activity for a fixed distance or duration.
 *
 * The rows are derived from the track data and written by the updater.
 *
 * @see BestEffortUpdater
 */
#[ORM\Table(name: 'best_effort')]
#[ORM\Index(name: 'account_type_length', columns: ['accountid', 'type', 'length'])]
#[ORM\Entity(readOnly: true)]
class BestEffort
{
    public function __construct(
        #[ORM\Id]
        #[ORM\ManyToOne(targetEntity: Training::class)]
        #[ORM\JoinColumn(name: 'activity_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
        public readonly Training $activity,
        #[ORM\Id]
        #[ORM\Column(name: 'type', type: Types::STRING, length: 10, enumType: BestEffortType::class)]
        public readonly BestEffortType $type,
        #[ORM\Id]
        #[ORM\Column(name: 'length', type: Types::INTEGER, options: [
            'unsigned' => true,
        ])]
        public readonly int $length,
        #[ORM\Column(name: 'value', type: 'casted_decimal_2', precision: 10, scale: 2, options: [
            'unsigned' => true,
        ])]
        public readonly float $value,
        #[ORM\ManyToOne(targetEntity: Account::class)]
        #[ORM\JoinColumn(name: 'accountid', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        public readonly Account $account
    ) {}
}
