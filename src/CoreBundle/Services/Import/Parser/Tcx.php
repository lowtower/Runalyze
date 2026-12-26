<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

use SimpleXMLElement;

final class Tcx extends AbstractMultipleParser implements FileContentAwareParserInterface, PauseDetectionCapableParserInterface
{
    use XmlParserTrait;
    use PauseDetectionCapableTrait;

    private bool $IsFromRuntastic = false;

    public function parse(): void
    {
        $this->checkOrigin();
        $this->parseMultiSportSessions();
        $this->parseStandardActivities();
        $this->parseCourses();
    }

    private function checkOrigin(): void
    {
        $this->IsFromRuntastic = str_contains((string) ($this->Xml['creator'] ?? ''), 'runtastic');
    }

    private function parseMultiSportSessions(): void
    {
        if (! isset($this->Xml->Activities->MultiSportSession)) {
            return;
        }

        if (isset($this->Xml->Activities->MultiSportSession->FirstSport)) {
            foreach ($this->Xml->Activities->MultiSportSession->FirstSport as $sport) {
                foreach ($sport->Activity as $activity) {
                    $this->parseSingleActivity($activity);
                }
            }
        }

        if (isset($this->Xml->Activities->MultiSportSession->NextSport)) {
            foreach ($this->Xml->Activities->MultiSportSession->NextSport as $sport) {
                foreach ($sport->Activity as $activity) {
                    $this->parseSingleActivity($activity);
                }
            }
        }
    }

    private function parseStandardActivities(): void
    {
        if (isset($this->Xml->Activities->Activity)) {
            foreach ($this->Xml->Activities->Activity as $activity) {
                $this->parseSingleActivity($activity);
            }
        }
    }

    private function parseCourses(): void
    {
        if (isset($this->Xml->Courses->Course)) {
            foreach ($this->Xml->Courses->Course as $course) {
                $this->parseSingleActivityWith(new TcxCourse($course));
            }
        }
    }

    private function parseSingleActivity(SimpleXMLElement $activity): void
    {
        $parser = $this->IsFromRuntastic ? new TcxActivityRuntastic($activity) : new TcxActivity($activity);

        $this->parseSingleActivityWith($parser);
    }

    private function parseSingleActivityWith(ParserInterface $parser): void
    {
        if ($parser instanceof PauseDetectionCapableParserInterface) {
            $parser->activatePauseDetection($this->DetectPauses);
        }

        $parser->parse();

        $this->Container[] = $parser->getActivityDataContainer();
    }
}
