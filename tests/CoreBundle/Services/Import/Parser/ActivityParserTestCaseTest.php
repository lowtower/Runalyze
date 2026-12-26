<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Services\Import\Parser;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Services\Import\Parser\Tcx;

#[Group('import')]
final class ActivityParserTestCaseTest extends AbstractActivityParserTestCase
{
    private const string FILE_WITH_ONE_ACTIVITY = 'tcx/Indoor-Training.tcx';

    private const string FILE_WITH_THREE_ACTIVITIES = 'tcx/Multisport.tcx';

    public function testSingleContainerIsTheOnlyParsedActivity(): void
    {
        $this->parseFile(new Tcx(), self::FILE_WITH_ONE_ACTIVITY);

        $this->assertSame($this->Containers, [$this->Container]);
    }

    public function testSingleContainerIsUnavailableBeforeParsing(): void
    {
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessageIsOrContains('Expected exactly one parsed activity, got 0.');

        $this->Container->Metadata->getTimestamp();
    }

    public function testSingleContainerIsUnavailableForMultipleActivities(): void
    {
        $this->parseFile(new Tcx(), self::FILE_WITH_THREE_ACTIVITIES);

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessageIsOrContains('Expected exactly one parsed activity, got 3.');

        $this->Container->Metadata->getTimestamp();
    }
}
