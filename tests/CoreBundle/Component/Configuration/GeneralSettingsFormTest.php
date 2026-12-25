<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration;

use ArrayObject;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\GeneralSettingsForm;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsField;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Tests\Fake\FakeTranslator;
use RuntimeException;

#[Group('default')]
final class GeneralSettingsFormTest extends TestCase
{
    /**
     * @var ArrayObject<int, array{string, string, string}>
     */
    private ArrayObject $writes;

    protected function setUp(): void
    {
        $this->writes = new ArrayObject();
    }

    public function testEveryFieldBelongsToAKnownSettingOfItsCategory(): void
    {
        $configuration = new RunalyzeConfigurationList(new FakeTranslator());
        $defaults = $configuration->getDefaultVariablesByCategory();

        foreach ($this->createForm()->fieldsets as $fieldset) {
            $this->assertNotEmpty($fieldset->fields);

            foreach ($fieldset->fields as $field) {
                $this->assertArrayHasKey($field->name, $defaults[$fieldset->category]);
            }
        }
    }

    public function testFieldsShowTheDefaultValuesOfTheConfiguration(): void
    {
        $defaults = array_merge(...array_values(new RunalyzeConfigurationList(new FakeTranslator())->getDefaultVariablesByCategory()));

        foreach ($this->createForm()->getFields() as $field) {
            $this->assertSame($defaults[$field->name], $field->getValue(), $field->name);
        }
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function storedValues(): iterable
    {
        yield 'checkbox' => ['activity-view.PACE_HIDE_OUTLIERS', 'true', 'true'];
        yield 'integer' => ['vo2max.VO2MAX_DAYS', '14', '14'];
        yield 'decimal' => ['basic-endurance.BE_PERCENTAGE_WEEK_KM', '0.5', '0.5'];
        yield 'decimal with comma' => ['basic-endurance.BE_PERCENTAGE_WEEK_KM', '0,5', '0.5'];
        yield 'decimal above the maximum' => ['vo2max.VO2MAX_MANUAL_CORRECTOR', '3.5', '2'];
        yield 'text' => ['activity-form.PLZ', 'Berlin, de', 'Berlin, de'];
        yield 'select' => ['general.WEIGHT_UNIT', 'lbs', 'lbs'];
        yield 'unknown select option' => ['activity-view.TRAINING_DECIMALS', '7', '1'];
        yield 'sport' => ['general.MAINSPORT', '42', '42'];
        yield 'background image' => ['design.DESIGN_BG_FILE', 'leer.png', 'leer.png'];
        yield 'background image with path' => ['design.DESIGN_BG_FILE', 'public/assets/v2.x/img/backgrounds/leer.png', 'leer.png'];
    }

    #[DataProvider('storedValues')]
    public function testFieldsShowStoredValues(string $setting, string $storedValue, string $displayedValue): void
    {
        $form = $this->createForm([
            $setting => $storedValue,
        ]);

        $this->assertSame($displayedValue, $this->getField($form, substr((string) strrchr($setting, '.'), 1))->getValue());
    }

    public function testSportOptionsAreOfferedAsMainSport(): void
    {
        $form = $this->createForm([
            'general.MAINSPORT' => '2',
        ], [
            1 => 'Running',
            2 => 'Cycling',
        ]);

        $this->assertSame([
            [
                'value' => '1',
                'label' => 'Running',
                'selected' => false,
            ],
            [
                'value' => '2',
                'label' => 'Cycling',
                'selected' => true,
            ],
        ], $this->getField($form, 'MAINSPORT')->getChoices());
    }

    public function testBackgroundImagesAreOfferedInAlphabeticalOrder(): void
    {
        $choices = array_column($this->getField($this->createForm(), 'DESIGN_BG_FILE')->getChoices(), 'value');
        $sortedChoices = $choices;
        sort($sortedChoices);

        $this->assertContains('runalyze.jpg', $choices);
        $this->assertContains('leer.png', $choices);
        $this->assertSame($sortedChoices, $choices);
    }

    public function testMissingBackgroundImageIsNotOffered(): void
    {
        $choices = $this->getField($this->createForm([
            'design.DESIGN_BG_FILE' => 'script.php',
        ]), 'DESIGN_BG_FILE')->getChoices();

        $this->assertNotContains('script.php', array_column($choices, 'value'));
        $this->assertNotContains(true, array_column($choices, 'selected'));
    }

    public function testFormsAreIndependent(): void
    {
        $settings = [
            'DISTANCE_UNIT_SYSTEM' => 'imperial',
        ];
        $firstForm = $this->createForm([
            'general.DISTANCE_UNIT_SYSTEM' => 'metric',
        ]);
        $secondForm = $this->createForm([
            'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
        ]);

        $this->assertSame([], $secondForm->applyValidatedSettings($settings, $this->recordWrites()));
        $this->assertCount(1, $firstForm->applyValidatedSettings($settings, $this->recordWrites()));
        $this->assertSame([], $firstForm->applyValidatedSettings($settings, $this->recordWrites()));
        $this->assertSame([['general', 'DISTANCE_UNIT_SYSTEM', 'imperial']], $this->writes->getArrayCopy());
    }

    public function testOnlyChangedSettingsArePersistedInTheirCategory(): void
    {
        $changedFields = $this->createForm()->applyValidatedSettings([
            'PLZ' => 'Berlin, de',
            'DISTANCE_UNIT_SYSTEM' => 'imperial',
            'TSB_IN_PERCENT' => true,
            'COMPUTE_KCAL' => false,
            'VO2MAX_MANUAL_CORRECTOR' => 0.85,
            'ATL_DAYS' => 10,
            'CTL_DAYS' => 42,
            'VO2MAX_MANUAL_VALUE' => '',
        ], $this->recordWrites());

        $this->assertSame([
            ['general', 'DISTANCE_UNIT_SYSTEM', 'imperial'],
            ['activity-form', 'COMPUTE_KCAL', 'false'],
            ['activity-form', 'PLZ', 'Berlin, de'],
            ['vo2max', 'VO2MAX_MANUAL_CORRECTOR', '0.85'],
            ['trimp', 'ATL_DAYS', '10'],
            ['trimp', 'TSB_IN_PERCENT', 'true'],
        ], $this->writes->getArrayCopy());
        $this->assertSame([
            'DISTANCE_UNIT_SYSTEM',
            'COMPUTE_KCAL',
            'PLZ',
            'VO2MAX_MANUAL_CORRECTOR',
            'ATL_DAYS',
            'TSB_IN_PERCENT',
        ], array_column($changedFields, 'name'));
    }

    public function testManualCorrectorCanBeRemoved(): void
    {
        $this->createForm([
            'vo2max.VO2MAX_MANUAL_CORRECTOR' => '0.85',
        ])->applyValidatedSettings([
            'VO2MAX_MANUAL_CORRECTOR' => null,
        ], $this->recordWrites());

        $this->assertSame([['vo2max', 'VO2MAX_MANUAL_CORRECTOR', '']], $this->writes->getArrayCopy());
    }

    public function testExceptionWhilePersistingPropagates(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Persistence failed');

        $this->createForm()->applyValidatedSettings([
            'PLZ' => 'Berlin, de',
        ], static fn (): never => throw new RuntimeException('Persistence failed'));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function reloadFlags(): iterable
    {
        yield 'distance unit' => ['DISTANCE_UNIT_SYSTEM', ReloadFlag::ALL];
        yield 'weight unit' => ['WEIGHT_UNIT', ReloadFlag::PLUGINS];
        yield 'week start' => ['WEEK_START', ReloadFlag::PAGE];
        yield 'plot mode' => ['TRAINING_PLOT_MODE', ReloadFlag::TRAINING];
        yield 'calendar labels' => ['DB_SHOW_DATASET_LABELS', ReloadFlag::DATA_BROWSER];
        yield 'fixed VO2max' => ['VO2MAX_MANUAL_VALUE', ReloadFlag::PLUGINS];
        yield 'TSB in percent' => ['TSB_IN_PERCENT', ReloadFlag::PLUGINS];
        yield 'weather location' => ['PLZ', ReloadFlag::NONE];
    }

    #[DataProvider('reloadFlags')]
    public function testFieldsKnowWhatHasToBeReloaded(string $name, int $reloadFlag): void
    {
        $this->assertSame($reloadFlag, $this->getField($this->createForm(), $name)->reloadFlag);
    }

    /**
     * @param array<string, string> $settings
     * @param array<int, string> $sportOptions
     */
    private function createForm(array $settings = [], array $sportOptions = []): GeneralSettingsForm
    {
        return GeneralSettingsForm::fromConfiguration(new RunalyzeConfigurationList(new FakeTranslator(), $settings), $sportOptions);
    }

    private function getField(GeneralSettingsForm $form, string $name): SettingsField
    {
        $field = array_find($form->getFields(), static fn (SettingsField $field): bool => $field->name === $name);
        $this->assertInstanceOf(SettingsField::class, $field);

        return $field;
    }

    /**
     * @return Closure(string, string, string): void
     */
    private function recordWrites(): Closure
    {
        return function (string $category, string $key, string $value): void {
            $this->writes[] = [$category, $key, $value];
        };
    }
}
