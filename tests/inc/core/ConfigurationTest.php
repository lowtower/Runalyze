<?php

declare(strict_types=1);

namespace Runalyze;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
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
