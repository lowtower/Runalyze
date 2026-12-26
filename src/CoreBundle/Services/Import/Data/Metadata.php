<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Data;

use DateTime;
use Exception;
use Runalyze\Bundle\CoreBundle\Component\Date\LocalTime;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;

final class Metadata
{
    /**
     * @var int|null timestamp in local time, i.e. assuming the activity was in utc
     */
    private ?int $Timestamp = null;

    /**
     * @var int|null timezone offset in minutes
     */
    private ?int $TimezoneOffset = null;

    private string $SportName = '';

    private ?InternalSport $InternalSport = null;

    private string $TypeName = '';

    private string $Creator = '';

    private string $CreatorDetails = '';

    private string $Description = '';

    private string $Notes = '';

    private string $RouteDescription = '';

    /**
     * @var string[]
     */
    private array $EquipmentNames = [];

    private string $UploadedFilename = '';

    private string $WorkoutName = '';

    /**
     * @param null|int $timestampAssumingUTC timestamp in local time, i.e. assuming the activity was in utc
     * @param null|int $timezoneOffset [min]
     */
    public function setTimestamp(?int $timestampAssumingUTC, ?int $timezoneOffset = null): void
    {
        $this->Timestamp = $timestampAssumingUTC;
        $this->TimezoneOffset = $timezoneOffset;
    }

    /**
     * @return int|null timestamp in local time, i.e. assuming the activity was in utc
     */
    public function getTimestamp(): ?int
    {
        return $this->Timestamp;
    }

    /**
     * @param null|int $timezoneOffset [min]
     */
    public function setTimezoneOffset(?int $timezoneOffset): void
    {
        $this->TimezoneOffset = $timezoneOffset;
    }

    /**
     * @return int|null timezone offset in minutes
     */
    public function getTimezoneOffset(): ?int
    {
        return $this->TimezoneOffset;
    }

    public function interpretTimestampAsServerTime(int $timestamp): void
    {
        $this->TimezoneOffset = (int) round(new DateTime()->setTimestamp($timestamp)->getOffset() / 60);
        $this->Timestamp = LocalTime::fromServerTime($timestamp)->getTimestamp();
    }

    public function setTimestampAndTimezoneOffsetFrom(string $stringWithTimezoneInformation): void
    {
        try {
            $dateTime = new DateTime($stringWithTimezoneInformation);

            $this->setTimestamp(
                $dateTime->getTimestamp() + $dateTime->getOffset(),
                (int) round($dateTime->getOffset() / 60)
            );
        } catch (Exception) {
            // Invalid date
        }
    }

    /**
     * @param string $string if this string ends with 'Z', its interpreted as in server timezone
     */
    public function setTimestampAndTimezoneOffsetWithUtcFixFrom(string $string): void
    {
        if (str_ends_with($string, 'Z')) {
            $timestamp = strtotime(substr($string, 0, -1) . ' UTC');

            if ($timestamp === false) {
                return;
            }

            $localTimestamp = LocalTime::fromServerTime($timestamp)->getTimestamp();

            $this->setTimestamp(
                $localTimestamp,
                (int) round(new DateTime()->setTimestamp($timestamp)->getOffset() / 60)
            );
        } else {
            $this->setTimestampAndTimezoneOffsetFrom($string);
        }
    }

    public function setSportName(string $sportName): void
    {
        $this->SportName = $sportName;
    }

    public function getSportName(): string
    {
        return $this->SportName;
    }

    public function setInternalSport(?InternalSport $sport): void
    {
        $this->InternalSport = $sport;
    }

    public function getInternalSport(): ?InternalSport
    {
        return $this->InternalSport;
    }

    public function setTypeName(string $typeName): void
    {
        $this->TypeName = $typeName;
    }

    public function getTypeName(): string
    {
        return $this->TypeName;
    }

    public function setCreator(string $creator, string $creatorDetails = ''): void
    {
        $this->Creator = $creator;
        $this->CreatorDetails = $creatorDetails;
    }

    public function getCreator(): string
    {
        return $this->Creator;
    }

    public function getCreatorDetails(): string
    {
        return $this->CreatorDetails;
    }

    public function setDescription(string $description): void
    {
        $this->Description = $description;
    }

    public function getDescription(): string
    {
        return $this->Description;
    }

    public function setNotes(string $notes): void
    {
        $this->Notes = $notes;
    }

    public function getNotes(): string
    {
        return $this->Notes;
    }

    public function setRouteDescription(string $description): void
    {
        $this->RouteDescription = $description;
    }

    public function getRouteDescription(): string
    {
        return $this->RouteDescription;
    }

    public function addEquipment(string $name): void
    {
        $this->EquipmentNames[] = $name;
    }

    /**
     * @return string[]
     */
    public function getEquipmentNames(): array
    {
        return $this->EquipmentNames;
    }

    public function setUploadedFilename(string $filename): void
    {
        $this->UploadedFilename = $filename;
    }

    public function getUploadedFilename(): string
    {
        return $this->UploadedFilename;
    }

    public function setWorkoutName(string $workoutName): void
    {
        $this->WorkoutName = $workoutName;
    }

    public function getWorkoutName(): string
    {
        return $this->WorkoutName;
    }

    /**
     * Takes over the values that are missing here. The equipment of both is kept.
     */
    public function fillFrom(self $other): void
    {
        if ($this->Timestamp === null) {
            $this->Timestamp = $other->Timestamp;
            $this->TimezoneOffset = $other->TimezoneOffset;
        }

        $this->InternalSport ??= $other->InternalSport;
        foreach (['SportName', 'TypeName', 'Creator', 'CreatorDetails', 'Description', 'Notes', 'RouteDescription'] as $property) {
            if ($this->{$property} === '') {
                $this->{$property} = $other->{$property};
            }
        }

        $this->EquipmentNames = [...$this->EquipmentNames, ...$other->EquipmentNames];
    }
}
