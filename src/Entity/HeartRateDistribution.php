<?php

declare(strict_types=1);

namespace App\Entity;

use App\Component\Activity\Intensity\HeartRateDistributionUpdater;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Time of an activity at each heart rate.
 *
 * The rows are derived from the track data and written by the updater.
 *
 * @see HeartRateDistributionUpdater
 */
#[ORM\Table(name: 'heart_rate_distribution')]
#[ORM\Entity(readOnly: true)]
class HeartRateDistribution
{
    /**
     * @param array<int, int> $seconds by heart rate [bpm]
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne(targetEntity: Training::class)]
        #[ORM\JoinColumn(name: 'activity_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
        public readonly Training $activity,
        #[ORM\Column(name: 'seconds', type: Types::JSON)]
        public readonly array $seconds,
        #[ORM\ManyToOne(targetEntity: Account::class)]
        #[ORM\JoinColumn(name: 'accountid', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        public readonly Account $account
    ) {}
}
