<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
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
use Runalyze\Profile\Athlete\Gender;
use Runalyze\Profile\View\DataBrowserRowProfile;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Translation\TranslatorRegistry;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormRegistryInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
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
