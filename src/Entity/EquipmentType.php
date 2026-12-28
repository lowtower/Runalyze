<?php

namespace App\Entity;

use App\Entity\Common\AccountRelatedEntityInterface;
use App\Entity\Common\IdentifiableEntityInterface;
use App\Entity\Common\RequiredIdTrait;
use App\Repository\EquipmentTypeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'equipment_type')]
#[ORM\Entity(repositoryClass: EquipmentTypeRepository::class)]
class EquipmentType implements IdentifiableEntityInterface, AccountRelatedEntityInterface
{
    use RequiredIdTrait;

    /**
     * @var int only one equipment object can be used at once
     */
    public const int CHOICE_SINGLE = 0;

    /**
     * @var int multiple equipment objects can be used at once
     */
    public const int CHOICE_MULTIPLE = 1;

    #[ORM\Column(name: 'id', type: \Doctrine\DBAL\Types\Types::INTEGER, precision: 10, nullable: false, options: [
        'unsigned' => true,
    ])]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    private ?int $id = null;

    #[ORM\Column(name: 'name', type: \Doctrine\DBAL\Types\Types::STRING, length: 50, nullable: false)]
    private string $name = '';

    /**
     * @see self::CHOICE_SINGLE
     * @see self::CHOICE_MULTIPLE
     */
    #[ORM\Column(name: 'input', type: 'tinyint', options: [
        'unsigned' => true,
    ])]
    private int $input = 0;

    /**
     * @var ?int [km]
     */
    #[ORM\Column(name: 'max_km', type: \Doctrine\DBAL\Types\Types::INTEGER, nullable: true, options: [
        'unsigned' => true,
    ])]
    private ?int $maxKm = null;

    /**
     * @var ?int [s]
     */
    #[ORM\Column(name: 'max_time', type: \Doctrine\DBAL\Types\Types::INTEGER, nullable: true, options: [
        'unsigned' => true,
    ])]
    private ?int $maxTime = null;

    #[ORM\JoinColumn(name: 'accountid', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    #[ORM\ManyToOne(targetEntity: Account::class, inversedBy: 'equipmentTypes')]
    private Account $account;

    /**
     * @var Collection<int, Sport>
     */
    #[ORM\JoinTable(name: 'equipment_sport')]
    #[ORM\JoinColumn(name: 'equipment_typeid', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'sportid', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\ManyToMany(targetEntity: Sport::class, inversedBy: 'equipmentType')]
    private Collection $sport;

    /**
     * @var Collection<int, Equipment>
     */
    #[ORM\OneToMany(targetEntity: Equipment::class, mappedBy: 'type', cascade: ['persist'], fetch: 'EXTRA_LAZY')]
    protected Collection $equipment;

    public function __construct()
    {
        $this->sport = new ArrayCollection();
        $this->equipment = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @see self::CHOICE_SINGLE
     * @see self::CHOICE_MULTIPLE
     */
    public function setInput(int $input): self
    {
        $this->input = $input;

        return $this;
    }

    /**
     * @see self::CHOICE_SINGLE
     * @see self::CHOICE_MULTIPLE
     */
    public function getInput(): int
    {
        return $this->input;
    }

    public function allowsMultipleValues(): bool
    {
        return $this->input === self::CHOICE_MULTIPLE;
    }

    /**
     * @param ?int $maxKm [km]
     */
    public function setMaxKm(?int $maxKm): self
    {
        $this->maxKm = $maxKm;

        return $this;
    }

    /**
     * @return ?int [km]
     */
    public function getMaxKm(): ?int
    {
        return $this->maxKm;
    }

    public function hasMaximalDistance(): bool
    {
        return $this->maxKm !== null && $this->maxKm > 0;
    }

    /**
     * @param ?int $maxTime [s]
     */
    public function setMaxTime(?int $maxTime): self
    {
        $this->maxTime = $maxTime;

        return $this;
    }

    /**
     * @return ?int [s]
     */
    public function getMaxTime(): ?int
    {
        return $this->maxTime;
    }

    public function hasMaximalDuration(): bool
    {
        return $this->maxTime !== null && $this->maxTime > 0;
    }

    /**
     * @param float $distance [km]
     * @param int $time [s]
     */
    public function isLimitReached(float $distance, int $time): bool
    {
        return ($this->hasMaximalDistance() && $distance >= $this->maxKm)
            || ($this->hasMaximalDuration() && $time >= $this->maxTime);
    }

    public function setAccount(Account $account): self
    {
        $this->account = $account;

        return $this;
    }

    public function getAccount(): Account
    {
        return $this->account;
    }

    public function addSport(Sport $sport): self
    {
        $this->sport->add($sport);

        return $this;
    }

    public function removeSport(Sport $sport): void
    {
        $this->sport->removeElement($sport);
    }

    /**
     * @return Collection<int, Sport>
     */
    public function getSport(): Collection
    {
        return $this->sport;
    }

    /**
     * @return Collection<int, Equipment>
     */
    public function getEquipment(): Collection
    {
        return $this->equipment;
    }
}
