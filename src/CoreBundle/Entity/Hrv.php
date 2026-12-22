<?php

namespace Runalyze\Bundle\CoreBundle\Entity;

use Doctrine\ORM\Mapping as ORM;
use Runalyze\Bundle\CoreBundle\Entity\Common\AccountRelatedEntityInterface;
use Runalyze\Bundle\CoreBundle\Repository\HrvRepository;

#[ORM\Table(name: 'hrv')]
#[ORM\Entity(repositoryClass: HrvRepository::class)]
class Hrv implements AccountRelatedEntityInterface
{
    /**
     * @var array<int, int|float|null>|null
     */
    #[ORM\Column(name: 'data', type: 'pipe_array', nullable: true)]
    private ?array $data = null;

    #[ORM\JoinColumn(name: 'accountid', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    #[ORM\ManyToOne(targetEntity: Account::class)]
    private Account $account;

    #[ORM\JoinColumn(name: 'activityid', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    #[ORM\OneToOne(targetEntity: Training::class, inversedBy: 'hrv')]
    private Training $activity;

    /**
     * @param array<int, int|float|null>|null $data
     */
    public function setData(?array $data = null): self
    {
        $this->data = $data;

        return $this;
    }

    /**
     * @return array<int, int|float|null>|null
     */
    public function getData(): ?array
    {
        return $this->data;
    }

    public function setAccount(Account $account): self
    {
        $this->account = $account;

        return $this;
    }

    public function getAccount(): ?Account
    {
        return $this->account ?? null;
    }

    public function setActivity(Training $activity): self
    {
        $this->activity = $activity;

        return $this;
    }

    public function getActivity(): ?Training
    {
        return $this->activity ?? null;
    }
}
