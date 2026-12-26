<?php

declare(strict_types=1);

namespace Runalyze\Dataset;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Account\Athlete;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\HeartRate;
use Runalyze\Dataset\Keys\HeartrateAverage;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class KeysTest extends TestCase
{
    public function testAllIDs(): void
    {
        $translator = new FakeTranslator();
        foreach (Keys::getEnum() as $id) {
            $this->assertSame($id, Keys::get($id, $translator)->id());
            $this->assertSame($id, Keys::get((string) $id, $translator)->id());
        }
    }

    public function testJoinedKeysDeclareACompleteProjection(): void
    {
        $translator = new FakeTranslator();
        foreach (Keys::getEnum() as $id) {
            $key = Keys::get($id, $translator);
            if (! $key->requiresJoin()) {
                continue;
            }

            $definition = $key->joinDefinition('custom_');
            $this->assertNotSame('', $definition['column']);
            $this->assertStringContainsString('custom_', $definition['join']);
            $this->assertNotSame('', $definition['field']);
        }
    }

    public function testThatIDsAreUnique(): void
    {
        $this->assertEquals(
            Keys::getEnum(),
            array_unique(Keys::getEnum())
        );
    }

    public function testThatSummaryWorksForAllKeys(): void
    {
        foreach (Keys::getEnum() as $key) {
            $KeyObject = Keys::get($key, new FakeTranslator());
            $column = (array) $KeyObject->column();

            if ($KeyObject->isInDatabase() && $KeyObject->isShownInSummary()) {
                foreach ($column as $field) {
                    $result = SummaryMode::query($KeyObject->summaryMode(), $field, false);
                    $this->assertNotSame('', $result, sprintf('SummaryMode::query() returned an empty string for key "%s" (mode "%s").', $key, $KeyObject->summaryMode()));
                }
            }
        }
    }

    public function testThatLabelIsNeverEmpty(): void
    {
        foreach (Keys::getEnum() as $id) {
            $this->assertNotEmpty(Keys::get($id, new FakeTranslator())->label());
        }
    }

    public function testEmptyKeysForValuesNotInDatabase(): void
    {
        foreach (Keys::getEnum() as $id) {
            $Key = Keys::get($id, new FakeTranslator());

            if (! $Key->isInDatabase()) {
                $this->assertEquals('', $Key->column());
            }
        }
    }

    public function testVO2maxKeysDeclareBothColumnsIndependentlyOfAccountSettings(): void
    {
        $translator = new FakeTranslator();

        foreach ([Keys::VO2MAX_ICON, Keys::VO2MAX_VALUE] as $id) {
            $key = Keys::get($id, $translator);
            $this->assertSame(['vo2max', 'vo2max_with_elevation'], $key->column());
            $this->assertSame(SummaryMode::VO2MAX, $key->summaryMode());
        }
    }

    public function testHeartRateBarOmitsMissingValuesAndInvalidRanges(): void
    {
        $this->assertNull(HeartrateAverage::hrBarCssStyle(null));
        $this->assertNull(HeartrateAverage::hrBarCssStyle(new HeartRate(null)));
        $this->assertNull(HeartrateAverage::hrBarCssStyle(new HeartRate(0)));
        $this->assertNull(HeartrateAverage::hrBarCssStyle(new HeartRate(150, new Athlete(maximalHR: 100, restingHR: 100))));
        $this->assertNull(HeartrateAverage::hrBarCssStyle(new HeartRate(150, new Athlete(maximalHR: 100, restingHR: 110))));
    }

    public function testHeartRateBarUsesAthleteRangeOrDefaultBounds(): void
    {
        $this->assertSame([
            'class' => 'bar gray',
            'style' => '--perc: 50%;',
        ], HeartrateAverage::hrBarCssStyle(new HeartRate(130)));
        $this->assertSame([
            'class' => 'bar red',
            'style' => '--perc: 75%;',
        ], HeartrateAverage::hrBarCssStyle(new HeartRate(160, new Athlete(maximalHR: 200, restingHR: 40)), 'bar red'));
    }

    public function testInvalidKeyForGet(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Keys::get('key-ids-are-integers', new FakeTranslator());
    }
}
