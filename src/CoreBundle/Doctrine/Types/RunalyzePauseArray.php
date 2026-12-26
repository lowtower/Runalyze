<?php

namespace Runalyze\Bundle\CoreBundle\Doctrine\Types;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;
use JsonException;
use Runalyze\Bundle\CoreBundle\Component\Activity\Pause\Pause;
use Runalyze\Bundle\CoreBundle\Component\Activity\Pause\PauseCollection;

class RunalyzePauseArray extends Type
{
    public const string RUNALYZE_PAUSE_ARRAY = 'runalyze_pause_array';

    public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
    {
        return $platform->getClobTypeDeclarationSQL($column);
    }

    /**
     * @throws JsonException if the pauses cannot be encoded
     */
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (! ($value instanceof PauseCollection) || $value->isEmpty()) {
            return null;
        }

        $pauses = [];

        foreach ($value->getElements() as $pause) {
            $pauses[] = $this->getNativeValueForPause($pause);
        }

        return json_encode($pauses, JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): PauseCollection
    {
        $collection = new PauseCollection();

        if ($value !== null && trim($value) !== '') {
            $pauses = json_decode($value, true);

            if (is_array($pauses)) {
                foreach (array_filter($pauses, is_array(...)) as $pause) {
                    $collection->add($this->getPauseForNativeValue($pause));
                }
            }
        }

        return $collection;
    }

    /**
     * @return array<string, int|float>
     */
    protected function getNativeValueForPause(Pause $pause): array
    {
        return array_filter([
            'time' => $pause->getTimeIndex(),
            'duration' => $pause->getDuration(),
            'hr-start' => $pause->getHeartRateAtStart(),
            'hr-end' => $pause->getHeartRateAtEnd(),
            'hr-rec' => $pause->getHeartRateAtRecovery(),
            'time-rec' => $pause->getTimeUntilRecovery(),
            'pc' => $pause->getPerformanceCondition(),
        ], fn (float|int|null $value): bool => $value !== null);
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function getPauseForNativeValue(array $data): Pause
    {
        $data = array_filter($data, is_numeric(...));
        $pause = new Pause((int) ($data['time'] ?? 0), (float) ($data['duration'] ?? 0));

        if (isset($data['hr-start']) && isset($data['hr-end'])) {
            $pause->setHeartRateDetails((int) $data['hr-start'], (int) $data['hr-end']);
        }

        if (isset($data['hr-rec']) && isset($data['time-rec'])) {
            $pause->setRecoveryDetails((int) $data['hr-rec'], (int) $data['time-rec']);
        }

        if (isset($data['pc'])) {
            $pause->setPerformanceCondition((int) $data['pc']);
        }

        return $pause;
    }
}
