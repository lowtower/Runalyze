<?php

namespace App\Form\Tools\TrendAnalysis;

use App\Entity\Sport;
use App\Entity\Type;
use DateTime;

class TrendAnalysisData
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

    protected ?string $ValueToLookAt = null;

    /**
     * @param Sport[] $sports
     * @param Type[] $types
     * @param \DateTimeImmutable $today date of the account as UTC
     */
    public static function getDefault(array $sports, array $types, \DateTimeImmutable $today): self
    {
        $data = new self();
        $data->setSport($sports);
        $data->setType($types);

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
     * @param Sport[] $sports
     */
    public function setSport(array $sports): void
    {
        $this->Sport = $sports;
    }

    /**
     * @return Sport[]
     */
    public function getSport(): array
    {
        return $this->Sport;
    }

    /**
     * @param Type[] $types
     */
    public function setType(array $types): void
    {
        $this->Type = $types;
    }

    /**
     * @return Type[]
     */
    public function getType(): array
    {
        return $this->Type;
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
