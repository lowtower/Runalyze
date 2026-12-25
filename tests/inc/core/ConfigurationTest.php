<?php

declare(strict_types=1);

namespace Runalyze;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Configuration\Category\ActivityView;
use Runalyze\Configuration\Category\General;
use Runalyze\Tests\Fake\FakeTranslator;
use RuntimeException;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class ConfigurationTest extends TestCase
{
    public function testCategoriesUseTheirOwnTranslators(): void
    {
        $firstTranslator = $this->createStub(TranslatorInterface::class);
        $firstTranslator->method('trans')->willReturnCallback(static fn (string $id): string => 'first-' . $id);

        $secondTranslator = $this->createStub(TranslatorInterface::class);
        $secondTranslator->method('trans')->willReturnCallback(static fn (string $id): string => 'second-' . $id);

        $firstGeneral = new General($firstTranslator);

        $this->assertSame('first-Monday', $firstGeneral->weekStart()->valueAsLongString());
        $this->assertSame('second-Monday', new General($secondTranslator)->weekStart()->valueAsLongString());
        $this->assertSame('first-Monday', $firstGeneral->weekStart()->valueAsLongString());
    }

    public function testLegacyPresentationSettingsRetainLocalValues(): void
    {
        $translator = new FakeTranslator();
        $activityView = new ActivityView($translator);

        $this->assertSame('200points', $activityView->getPlotPrecision()->value());

        $activityView->setValues([
            'TRAINING_PLOT_PRECISION' => '100m',
        ]);

        $this->assertSame($activityView->plotPrecision(), $activityView->getPlotPrecision());
        $this->assertTrue($activityView->getPlotPrecision()->byDistance());
        $this->assertSame(100, $activityView->getPlotPrecision()->distanceStep());
        $this->assertSame('200points', new ActivityView($translator)->getPlotPrecision()->value());
    }

    public function testFailedCategoryCreationDoesNotAffectOtherInstances(): void
    {
        $translator = new FakeTranslator();
        $failingTranslator = $this->createStub(TranslatorInterface::class);
        $failingTranslator->method('trans')->willThrowException(new RuntimeException('Translation failed'));

        try {
            new General($failingTranslator);
            $this->fail('Category initialization should have failed.');
        } catch (RuntimeException $runtimeException) {
            $this->assertSame('Translation failed', $runtimeException->getMessage());
        }

        $this->assertSame('Monday', new General($translator)->weekStart()->valueAsLongString());
    }
}
