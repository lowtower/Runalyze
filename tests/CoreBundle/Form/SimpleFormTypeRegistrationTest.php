<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Conf;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Form\ActivityType;
use Runalyze\Bundle\CoreBundle\Form\BodyValuesType;
use Runalyze\Bundle\CoreBundle\Form\EquipmentCategoryType;
use Runalyze\Bundle\CoreBundle\Form\EquipmentType as EquipmentFormType;
use Runalyze\Bundle\CoreBundle\Form\MultiImporterType;
use Runalyze\Bundle\CoreBundle\Form\RaceResultType;
use Runalyze\Bundle\CoreBundle\Form\Settings\AccountType;
use Runalyze\Bundle\CoreBundle\Form\Settings\SportType;
use Runalyze\Bundle\CoreBundle\Form\Settings\SportTypeType;
use Runalyze\Bundle\CoreBundle\Form\Tools\Anova\AnovaType;
use Runalyze\Bundle\CoreBundle\Form\Tools\PosterType;
use Runalyze\Bundle\CoreBundle\Form\Tools\TrendAnalysis\TrendAnalysisType;
use Runalyze\Bundle\CoreBundle\Form\Type\ActivityEquipmentType;
use Runalyze\Bundle\CoreBundle\Form\Type\ActivityLapIntensityChoiceType;
use Runalyze\Bundle\CoreBundle\Form\Type\ActivityTypeChoiceType;
use Runalyze\Bundle\CoreBundle\Form\Type\DistanceType;
use Runalyze\Bundle\CoreBundle\Form\Type\ElevationType;
use Runalyze\Bundle\CoreBundle\Form\Type\EnergyType;
use Runalyze\Bundle\CoreBundle\Form\Type\HrZoneBoundType;
use Runalyze\Bundle\CoreBundle\Form\Type\SportChoiceType;
use Runalyze\Bundle\CoreBundle\Form\Type\TemperatureType;
use Runalyze\Bundle\CoreBundle\Form\Type\WeightType;
use Runalyze\Bundle\CoreBundle\Form\Type\WindSpeedType;
use Runalyze\Bundle\CoreBundle\Repository\ConfRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Profile\Athlete\Gender;
use Runalyze\Profile\View\DataBrowserRowProfile;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Translation\TranslatorRegistry;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormRegistryInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('requiresKernel')]
final class SimpleFormTypeRegistrationTest extends KernelTestCase
{
    #[DataProvider('formTypes')]
    public function testFormTypeIsAvailableThroughSymfonyRegistry(string $type): void
    {
        self::bootKernel();

        $registry = self::getContainer()->get(FormRegistryInterface::class);

        $this->assertInstanceOf($type, $registry->getType($type)->getInnerType());
    }

    #[DataProvider('translatedFormTypes')]
    public function testTranslatedFormTypeIsAvailableWithoutRegisteredTranslator(string $type): void
    {
        self::bootKernel();

        $registry = self::getContainer()->get(FormRegistryInterface::class);
        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();
        $property->setValue(null, null);

        try {
            $this->assertInstanceOf($type, $registry->getType($type)->getInnerType());
            $this->assertFalse(TranslatorRegistry::has());
        } finally {
            $property->setValue(null, $originalTranslator);
        }
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function translatedFormTypes(): iterable
    {
        yield 'account settings' => [AccountType::class];
        yield 'sport settings' => [SportType::class];
        yield 'sport type settings' => [SportTypeType::class];
        yield 'anova' => [AnovaType::class];
        yield 'trend analysis' => [TrendAnalysisType::class];
    }

    public function testSettingsChoiceLabelsUseSymfonyTranslatorWithoutRegistry(): void
    {
        self::bootKernel();

        /** @var FormFactoryInterface $formFactory */
        $formFactory = self::getContainer()->get('form.factory');
        $translator = self::getContainer()->get('translator.default');
        $this->assertInstanceOf(TranslatorInterface::class, $translator);
        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();
        $property->setValue(null, null);

        try {
            $accountForm = $formFactory->create(AccountType::class);
            $typeForm = $formFactory->create(SportTypeType::class);

            $this->assertSame([
                'Deutsch' => 'de',
                'English' => 'en',
                'Polski' => 'pl',
                'Català' => 'ca',
                'Nederlandse' => 'nl',
                'Italiano' => 'it',
                'Español' => 'es',
                'Français' => 'fr',
            ], $accountForm->get('language')->getConfig()->getOption('choices'));
            $this->assertSame(Gender::getChoices($translator), $accountForm->get('gender')->getConfig()->getOption('choices'));
            $this->assertSame(DataBrowserRowProfile::getChoices($translator), $typeForm->get('displayMode')->getConfig()->getOption('choices'));
            $this->assertFalse(TranslatorRegistry::has());
        } finally {
            $property->setValue(null, $originalTranslator);
        }
    }

    /**
     * @param class-string $type
     */
    #[DataProvider('accountDependentFormTypes')]
    public function testAccountDependentFormRejectsMissingToken(string $type, string $message): void
    {
        self::bootKernel();

        /** @var FormFactoryInterface $formFactory */
        $formFactory = self::getContainer()->get('form.factory');
        $tokenStorage = self::getContainer()->get(TokenStorageInterface::class);
        $this->assertInstanceOf(TokenStorageInterface::class, $tokenStorage);
        $originalToken = $tokenStorage->getToken();
        $tokenStorage->setToken(null);

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessageIsOrContains($message);

            $formFactory->create($type, $type === SportType::class ? new Sport() : null);
        } finally {
            $tokenStorage->setToken($originalToken);
        }
    }

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function accountDependentFormTypes(): iterable
    {
        yield 'sport settings' => [SportType::class, 'Sport type must have a valid account token.'];
        yield 'anova' => [AnovaType::class, 'Anova type must have a valid account token.'];
        yield 'trend analysis' => [TrendAnalysisType::class, 'Trend analysis type must have a valid account token.'];
    }

    public function testUnitFormTypesDisplayTheirNamedUnits(): void
    {
        self::bootKernel();

        /** @var FormFactoryInterface $formFactory */
        $formFactory = self::getContainer()->get('form.factory');
        $units = new RunalyzeConfigurationList(new FakeTranslator())->getUnitSystem();

        foreach ([
            DistanceType::class => $units->getDistanceUnit(),
            ElevationType::class => $units->getElevationUnit(),
            EnergyType::class => $units->getEnergyUnit(),
            TemperatureType::class => $units->getTemperatureUnit(),
            WeightType::class => $units->getWeightUnit(),
            WindSpeedType::class => $units->getWindSpeedUnit(),
        ] as $formType => $unit) {
            $view = $formFactory->create($formType, 1)->createView();

            $this->assertSame($unit->getAppendix(), $view->vars['input_unit'], $formType);
        }
    }

    #[DataProvider('unitFormTypes')]
    public function testUnitFormsKeepTheirOwnConversionsAcrossAccountChanges(
        string $type,
        int $value,
        string $defaultUnit,
        string $customUnit,
        string $customValue,
        float $submittedValue
    ): void {
        self::bootKernel();
        $container = self::getContainer();
        $first = new Account();
        $second = new Account();
        $settings = [];
        foreach ([
            'DISTANCE_UNIT_SYSTEM' => 'imperial',
            'ENERGY_UNIT' => 'kJ',
            'TEMPERATURE_UNIT' => '°F',
            'WEIGHT_UNIT' => 'lbs',
        ] as $key => $unit) {
            $settings[] = new Conf()->setCategory('general')->setKey($key)->setValue($unit);
        }

        $repository = $this->createStub(ConfRepository::class);
        $repository->method('findForAccount')->willReturnMap([[$first, []], [$second, $settings]]);
        $container->set(ConfRepository::class, $repository);
        $tokens = $container->get(TokenStorageInterface::class);
        $factory = $container->get(FormFactoryInterface::class);
        $this->assertInstanceOf(TokenStorageInterface::class, $tokens);
        $this->assertInstanceOf(FormFactoryInterface::class, $factory);

        $tokens->setToken(new UsernamePasswordToken($first, 'main'));
        $original = $factory->create($type, $value);
        $this->assertSame($defaultUnit, $original->createView()->vars['input_unit']);

        $tokens->setToken(new UsernamePasswordToken($second, 'main'));
        $custom = $factory->create($type, $value);
        $view = $custom->createView();
        $this->assertSame($customUnit, $view->vars['input_unit']);
        $this->assertSame($customValue, $view->vars['value']);
        if ($type === TemperatureType::class) {
            $this->assertSame('1', $view->vars['attr']['data-is-fahrenheit']);
        }
        if ($type === WindSpeedType::class) {
            $this->assertEqualsWithDelta(1.609344, $view->vars['attr']['data-base-unit-factor'], 0.000001);
        }

        $this->assertSame($defaultUnit, $original->createView()->vars['input_unit']);
        $tokens->setToken(null);
        $this->assertSame($defaultUnit, $factory->create($type, $value)->createView()->vars['input_unit']);
        $this->assertSame($customUnit, $custom->createView()->vars['input_unit']);
        $custom->submit('10');
        $this->assertTrue($custom->isSynchronized());
        $this->assertEqualsWithDelta($submittedValue, $custom->getData(), 0.00001);
    }

    /**
     * @return iterable<string, array{class-string, int, string, string, string, float}>
     */
    public static function unitFormTypes(): iterable
    {
        yield 'distance' => [DistanceType::class, 10, 'km', 'mi', '6.214', 16.09344];
        yield 'elevation' => [ElevationType::class, 100, 'm', 'ft', '328', 3.048];
        yield 'energy' => [EnergyType::class, 100, 'kcal', 'kJ', '419', 10 / 4.1868];
        yield 'temperature' => [TemperatureType::class, 10, '°C', '°F', '50', -12.0];
        yield 'weight' => [WeightType::class, 10, 'kg', 'lbs', '22.0', 10 / 2.204622];
        yield 'wind speed' => [WindSpeedType::class, 100, 'km/h', 'mph', '62', 16.0];
    }

    public function testNewFormsPickUpConfigurationChangesAndResetInTheSameKernel(): void
    {
        self::bootKernel();
        $manager = self::getContainer()->get(ConfigurationManager::class);
        $factory = self::getContainer()->get(FormFactoryInterface::class);
        $this->assertInstanceOf(ConfigurationManager::class, $manager);
        $this->assertInstanceOf(FormFactoryInterface::class, $factory);

        $this->assertSame('km', $factory->create(DistanceType::class)->createView()->vars['input_unit']);
        $manager->getList()->set('general.DISTANCE_UNIT_SYSTEM', 'imperial');
        $this->assertSame('mi', $factory->create(DistanceType::class)->createView()->vars['input_unit']);
        $manager->reset();
        $this->assertSame('km', $factory->create(DistanceType::class)->createView()->vars['input_unit']);
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function formTypes(): iterable
    {
        yield 'activity' => [ActivityType::class];
        yield 'activity equipment' => [ActivityEquipmentType::class];
        yield 'activity lap intensity' => [ActivityLapIntensityChoiceType::class];
        yield 'activity type choice' => [ActivityTypeChoiceType::class];
        yield 'body values' => [BodyValuesType::class];
        yield 'equipment category' => [EquipmentCategoryType::class];
        yield 'equipment' => [EquipmentFormType::class];
        yield 'multi importer' => [MultiImporterType::class];
        yield 'race result' => [RaceResultType::class];
        yield 'poster' => [PosterType::class];
        yield 'heart rate zone bound' => [HrZoneBoundType::class];
        yield 'sport choice' => [SportChoiceType::class];
    }
}
