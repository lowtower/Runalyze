<?php

declare(strict_types=1);

namespace Runalyze;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Parameter\Application\ActivityRoutePrivacy;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use RuntimeException;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class ConfigurationTest extends TestCase
{
    public function testLegacyChangesRemainLocalAndDoNotAffectAccountConfiguration(): void
    {
        $translator = new FakeTranslator();
        new LegacyStateFixture()->run(function () use ($translator): void {
            $accountConfiguration = new RunalyzeConfigurationList($translator, [
                'data.HF_MAX' => '182',
            ]);
            $legacyData = Configuration::Data($translator);

            $this->assertSame(200, $legacyData->HRmax());
            $legacyData->updateHRmax(190);

            $this->assertSame(190, Configuration::Data($translator)->HRmax());
            $this->assertSame(182, $accountConfiguration->getData()->getMaximalHeartRate());
        }, $translator);
    }

    public function testResetDiscardsCachedValuesAndRebuildsTranslatedCategories(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $firstTranslator = $this->createStub(TranslatorInterface::class);
            $firstTranslator->method('trans')->willReturnCallback(static fn (string $id): string => 'first-' . $id);

            $secondTranslator = $this->createStub(TranslatorInterface::class);
            $secondTranslator->method('trans')->willReturnCallback(static fn (string $id): string => 'second-' . $id);

            $firstData = Configuration::Data($firstTranslator);
            $firstGeneral = Configuration::General($firstTranslator);
            $firstData->updateHRmax(190);

            $this->assertSame($firstData, Configuration::Data($firstTranslator));
            $this->assertSame(190, $firstData->HRmax());
            $this->assertSame('first-Monday', $firstGeneral->weekStart()->valueAsLongString());

            Configuration::reset();

            $secondData = Configuration::Data($secondTranslator);
            $secondGeneral = Configuration::General($secondTranslator);
            $this->assertNotSame($firstData, $secondData);
            $this->assertNotSame($firstGeneral, $secondGeneral);
            $this->assertSame(200, $secondData->HRmax());
            $this->assertSame('second-Monday', $secondGeneral->weekStart()->valueAsLongString());
        });
    }

    public function testRemainingLegacyCategoriesAreCachedUntilReset(): void
    {
        $translator = new FakeTranslator();
        new LegacyStateFixture()->run(function () use ($translator): void {
            $browser = Configuration::DataBrowser($translator);
            $privacy = Configuration::Privacy($translator);
            $trimp = Configuration::Trimp($translator);
            $endurance = Configuration::BasicEndurance($translator);

            $this->assertFalse($browser->reverseMode());
            $this->assertFalse($privacy->listIsPublic());
            $this->assertSame(7, $trimp->daysForATL());
            $this->assertContains('BE_DAYS_FOR_WEEK_KM', $endurance->keys());

            $browser->setValues([
                'DB_REVERSE_MODE' => 'true',
            ]);
            $privacy->setValues([
                'TRAINING_LIST_PUBLIC' => 'true',
            ]);
            $trimp->setValues([
                'ATL_DAYS' => '10',
            ]);

            $this->assertSame($browser, Configuration::DataBrowser($translator));
            $this->assertSame($privacy, Configuration::Privacy($translator));
            $this->assertSame($trimp, Configuration::Trimp($translator));
            $this->assertSame($endurance, Configuration::BasicEndurance($translator));
            $this->assertTrue(Configuration::DataBrowser($translator)->reverseMode());
            $this->assertTrue(Configuration::Privacy($translator)->listIsPublic());
            $this->assertSame(10, Configuration::Trimp($translator)->daysForATL());

            Configuration::reset();

            $this->assertFalse(Configuration::DataBrowser($translator)->reverseMode());
            $this->assertFalse(Configuration::Privacy($translator)->listIsPublic());
            $this->assertSame(7, Configuration::Trimp($translator)->daysForATL());
            $this->assertNotSame($endurance, Configuration::BasicEndurance($translator));
        }, $translator);
    }

    public function testLegacyPresentationSettingsRetainConfiguredValuesUntilReset(): void
    {
        $translator = new FakeTranslator();
        new LegacyStateFixture()->run(function () use ($translator): void {
            $activityView = Configuration::ActivityView($translator);
            $privacy = Configuration::Privacy($translator);

            $this->assertSame('200points', $activityView->getPlotPrecision()->value());
            $this->assertTrue($privacy->RoutePrivacy()->showAlways());

            $activityView->setValues([
                'TRAINING_PLOT_PRECISION' => '100m',
            ]);
            $privacy->setValues([
                'TRAINING_MAP_PUBLIC_MODE' => ActivityRoutePrivacy::RACE,
            ]);

            $this->assertSame($activityView, Configuration::ActivityView($translator));
            $this->assertSame($activityView->plotPrecision(), $activityView->getPlotPrecision());
            $this->assertTrue($activityView->getPlotPrecision()->byDistance());
            $this->assertSame(100, $activityView->getPlotPrecision()->distanceStep());
            $this->assertTrue(Configuration::Privacy($translator)->RoutePrivacy()->showRace());

            Configuration::reset();

            $this->assertSame('200points', Configuration::ActivityView($translator)->getPlotPrecision()->value());
            $this->assertTrue(Configuration::Privacy($translator)->RoutePrivacy()->showAlways());
        }, $translator);
    }

    public function testFailedCategoryCreationDoesNotCacheIncompleteCategory(): void
    {
        $translator = new FakeTranslator();
        new LegacyStateFixture()->run(function () use ($translator): void {
            $data = Configuration::Data($translator);
            $data->updateHRmax(182);

            $failingTranslator = $this->createStub(TranslatorInterface::class);
            $failingTranslator->method('trans')->willThrowException(new RuntimeException('Translation failed'));

            try {
                Configuration::General($failingTranslator);
                $this->fail('Category initialization should have failed.');
            } catch (RuntimeException $runtimeException) {
                $this->assertSame('Translation failed', $runtimeException->getMessage());
            }

            $this->assertSame('Monday', Configuration::General($translator)->weekStart()->valueAsLongString());
            $this->assertSame($data, Configuration::Data($translator));
            $this->assertSame(182, $data->HRmax());
        }, $translator);
    }
}
