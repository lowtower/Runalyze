<?php

namespace App\Form\Tools\Anova;

use App\Entity\Sport;
use App\Entity\Type;
use DateTime;

class AnovaData
{
    protected ?DateTime $DateFrom = null;

    protected ?DateTime $DateTo = null;

    /**
     * @var Sport[]
     */
    protected array $Sport = [];

    /**
     * @var Type[]
     */
    protected array $Type = [];

    protected ?string $ValueToGroupBy = null;

    protected ?string $ValueToLookAt = null;

    /**
     * @param Sport[] $sport
     * @param Type[] $type
     * @param \DateTimeImmutable $today date of the account as UTC
     */
    public static function getDefault(array $sport, array $type, \DateTimeImmutable $today): self
    {
        $data = new self();
        $data->setSport($sport);
        $data->setType($type);

        $data->setDateFrom(\DateTime::createFromImmutable($today->sub(new \DateInterval('P6M'))));
        $data->setDateTo(\DateTime::createFromImmutable($today));

        return $data;
    }

    public function setDateFrom(?\DateTime $dateFrom): void
    {
        $this->DateFrom = $dateFrom?->setTimezone(new \DateTimeZone('UTC'));
    }

    public function getDateFrom(): ?DateTime
    {
        return $this->DateFrom;
    }

    /**
     * @throws \LogicException if no date has been set yet
     */
    public function getDateFromTimestamp(): int
    {
        if (! $this->DateFrom instanceof \DateTime) {
            throw new \LogicException('Cannot compute a timestamp for a date that has not been set.');
        }

        return $this->DateFrom
            ->setTimezone(new \DateTimeZone('UTC'))
            ->getTimestamp();
    }

    public function setDateTo(?\DateTime $dateTo): void
    {
        $this->DateTo = $dateTo?->setTimezone(new \DateTimeZone('UTC'));
    }

    public function getDateTo(): ?DateTime
    {
        return $this->DateTo;
    }

    /**
     * @throws \LogicException if no date has been set yet
     */
    public function getDateToTimestamp(): int
    {
        if (! $this->DateTo instanceof \DateTime) {
            throw new \LogicException('Cannot compute a timestamp for a date that has not been set.');
        }

        return $this->DateTo
            ->setTimezone(new \DateTimeZone('UTC'))
            ->setTime(23, 59, 00)
            ->getTimestamp();
    }

    /**
     * @param Sport[] $sport
     */
    public function setSport(array $sport): void
    {
        $this->Sport = $sport;
    }

    /**
     * @return Sport[]
     */
    public function getSport(): array
    {
        return $this->Sport;
    }

    /**
     * @param Type[] $type
     */
    public function setType(array $type): void
    {
        $this->Type = $type;
    }

    /**
     * @return Type[]
     */
    public function getType(): array
    {
        return $this->Type;
    }

    public function setValueToGroupBy(?string $valueToGroupBy): void
    {
        $this->ValueToGroupBy = $valueToGroupBy;
    }

    public function getValueToGroupBy(): ?string
    {
        return $this->ValueToGroupBy;
    }

    public function setValueToLookAt(?string $valueToLookAt): void
    {
        $this->ValueToLookAt = $valueToLookAt;
    }

    public function getValueToLookAt(): ?string
    {
        return $this->ValueToLookAt;
    }
}
