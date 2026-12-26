<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

use DateTime;
use Runalyze\Bundle\CoreBundle\Component\Activity\Pause\Pause;

final class Trk extends AbstractSingleParser implements FileContentAwareParserInterface
{
    use FileContentAwareParserTrait;

    private bool $IsStarted = false;

    private bool $IsPaused = false;

    private int $StartTime = 0;

    private int $PauseInSeconds = 0;

    public function parse(): void
    {
        $separator = "\r\n";
        $line = strtok($this->FileContent, $separator);

        while ($line !== false) {
            $this->parseLine($line);
            $line = strtok($separator);
        }

        $this->finishData();
    }

    private function finishData(): void
    {
        $this->Container->Metadata->setTimestamp(
            $this->StartTime,
            (int) round(new DateTime()->setTimestamp($this->StartTime)->getOffset() / 60)
        );
    }

    private function parseLine(string $line): void
    {
        $firstChar = substr($line, 0, 1);

        if ($firstChar === 'T') {
            $this->readTrackPoint($line);
        }
    }

    private function readTrackPoint(string $line): void
    {
        $values = preg_split('/[\s]+/', $line) ?: [];
        $num = count($values);

        if ($num < 7) {
            return;
        }

        $latitude = floatval($values[2]);
        $longitude = floatval($values[3]);
        $time = (int) strtotime($values[4] . ' ' . $values[5] . ' UTC') - $this->StartTime - $this->PauseInSeconds;

        if (! $this->IsStarted) {
            $this->IsStarted = true;
            $this->StartTime = $time;
            $time = 0;
        }

        if ($values[6] == 'N' && $time > 0) {
            $this->IsPaused = true;

            if ($time == end($this->Container->ContinuousData->Time)) {
                return;
            }
        } elseif ($this->IsPaused) {
            $this->IsPaused = false;

            if ($time > 0) {
                $currentPause = (int) ($time - end($this->Container->ContinuousData->Time));
                $this->PauseInSeconds += $currentPause;

                $this->Container->Pauses->add(new Pause(
                    (int) end($this->Container->ContinuousData->Time),
                    $currentPause
                ));
            }

            return;
        }

        $this->Container->ContinuousData->Time[] = $time;
        $this->Container->ContinuousData->Latitude[] = $latitude;
        $this->Container->ContinuousData->Longitude[] = $longitude;
        $this->Container->ContinuousData->Altitude[] = ($num > 7 && $values[7] != '-1') ? round((float) $values[7]) : null;
        $this->Container->ContinuousData->Temperature[] = ($num > 14 && $values[14] != '-1') ? round((float) $values[14]) : null;
        $this->Container->ContinuousData->HeartRate[] = ($num > 17 && $values[17] != '-1') ? round((float) $values[17]) : 0;
    }
}
