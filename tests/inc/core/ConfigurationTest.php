<?php

declare(strict_types=1);

namespace Runalyze;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ActivityRoutePrivacy;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Configuration\Category\ActivityView;
use Runalyze\Configuration\Category\BasicEndurance;
use Runalyze\Configuration\Category\Data;
use Runalyze\Configuration\Category\DataBrowser;
use Runalyze\Configuration\Category\General;
use Runalyze\Configuration\Category\Privacy;
use Runalyze\Configuration\Category\Trimp;
use Runalyze\Tests\Fake\FakeTranslator;
use RuntimeException;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class ConfigurationTest extends TestCase
{
    public function testLegacyCategoryChangesRemainLocalAndDoNotAffectAccountConfiguration(): void
    {
        $translator = new FakeTranslator();
        $accountConfiguration = new RunalyzeConfigurationList($translator, [
            'data.HF_MAX' => '182',
        ]);
        $legacyData = new Data($translator);

        $this->assertSame(200, $legacyData->HRmax());
        $legacyData->updateHRmax(190);

        $this->assertSame(190, $legacyData->HRmax());
        $this->assertSame(200, new Data($translator)->HRmax());
        $this->assertSame(182, $accountConfiguration->getData()->getMaximalHeartRate());
    }

    public function testCategoriesUseTheirOwnTranslatorsAndValues(): void
    {
        $firstTranslator = $this->createStub(TranslatorInterface::class);
        $firstTranslator->method('trans')->willReturnCallback(static fn (string $id): string => 'first-' . $id);

        $secondTranslator = $this->createStub(TranslatorInterface::class);
        $secondTranslator->method('trans')->willReturnCallback(static fn (string $id): string => 'second-' . $id);

        $firstData = new Data($firstTranslator);
        $firstGeneral = new General($firstTranslator);
        $firstData->updateHRmax(190);

        $this->assertSame(190, $firstData->HRmax());
        $this->assertSame('first-Monday', $firstGeneral->weekStart()->valueAsLongString());
        $this->assertSame(200, new Data($secondTranslator)->HRmax());
        $this->assertSame('second-Monday', new General($secondTranslator)->weekStart()->valueAsLongString());
        $this->assertSame('first-Monday', $firstGeneral->weekStart()->valueAsLongString());
    }

    public function testLegacyCategoriesDoNotShareConfiguredValues(): void
    {
        $translator = new FakeTranslator();
        $browser = new DataBrowser($translator);
        $privacy = new Privacy($translator);
        $trimp = new Trimp($translator);
        $endurance = new BasicEndurance($translator);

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

        $this->assertTrue($browser->reverseMode());
        $this->assertTrue($privacy->listIsPublic());
        $this->assertSame(10, $trimp->daysForATL());
        $this->assertFalse(new DataBrowser($translator)->reverseMode());
        $this->assertFalse(new Privacy($translator)->listIsPublic());
        $this->assertSame(7, new Trimp($translator)->daysForATL());
    }

    public function testLegacyPresentationSettingsRetainLocalValues(): void
    {
        $translator = new FakeTranslator();
        $activityView = new ActivityView($translator);
        $privacy = new Privacy($translator);

        $this->assertSame('200points', $activityView->getPlotPrecision()->value());
        $this->assertTrue($privacy->RoutePrivacy()->showAlways());

        $activityView->setValues([
            'TRAINING_PLOT_PRECISION' => '100m',
        ]);
        $privacy->setValues([
            'TRAINING_MAP_PUBLIC_MODE' => ActivityRoutePrivacy::RACE,
        ]);

        $this->assertSame($activityView->plotPrecision(), $activityView->getPlotPrecision());
        $this->assertTrue($activityView->getPlotPrecision()->byDistance());
        $this->assertSame(100, $activityView->getPlotPrecision()->distanceStep());
        $this->assertTrue($privacy->RoutePrivacy()->showRace());
        $this->assertSame('200points', new ActivityView($translator)->getPlotPrecision()->value());
        $this->assertTrue(new Privacy($translator)->RoutePrivacy()->showAlways());
    }

    public function testFailedCategoryCreationDoesNotAffectOtherInstances(): void
    {
        $translator = new FakeTranslator();
        $data = new Data($translator);
        $data->updateHRmax(182);

        $failingTranslator = $this->createStub(TranslatorInterface::class);
        $failingTranslator->method('trans')->willThrowException(new RuntimeException('Translation failed'));

        try {
            new General($failingTranslator);
            $this->fail('Category initialization should have failed.');
        } catch (RuntimeException $runtimeException) {
            $this->assertSame('Translation failed', $runtimeException->getMessage());
        }

        $this->assertSame('Monday', new General($translator)->weekStart()->valueAsLongString());
        $this->assertSame(182, $data->HRmax());
    }
}
