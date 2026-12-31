<?php

declare(strict_types=1);

namespace App\Tests\Services\Import;

use App\Component\Activity\Value\EnergySource;
use App\Entity\Conf;
use App\Entity\Equipment;
use App\Entity\Route;
use App\Entity\Sport;
use App\Entity\Type;
use App\Services\Configuration\ConfigurationManager;
use App\Services\Import\ActivityDataContainerToActivityContextConverter;
use App\Services\Import\Data\ActivityDataContainer;
use App\Services\Import\PlaceLookup;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\Stub;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Authentication\Token\PreAuthenticatedToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;

#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class ActivityDataContainerToActivityContextConverterTest extends AbstractFixturesAwareWebTestCase
{
    protected ActivityDataContainerToActivityContextConverter $Converter;

    protected ActivityDataContainer $Container;

    private MockClock $clock;

    private PlaceLookup&Stub $placeLookup;

    protected function setUp(): void
    {
        parent::setUp();

        $tokenStorage = new TokenStorage();
        $tokenStorage->setToken(
            new PreAuthenticatedToken(
                $this->getDefaultAccount(),
                'bar'
            )
        );
        $translator = new FakeTranslator();
        $this->Container = new ActivityDataContainer();
        $this->clock = new MockClock('2026-06-15 12:00:00 UTC');
        $this->placeLookup = $this->createStub(PlaceLookup::class);
        $this->Converter = new ActivityDataContainerToActivityContextConverter(
            $this->getEntityManager()->getRepository(Sport::class),
            $this->getEntityManager()->getRepository(Type::class),
            $this->getEntityManager()->getRepository(Equipment::class),
            new ConfigurationManager($this->getEntityManager()->getRepository(Conf::class), $tokenStorage, $translator),
            $this->clock,
            $this->placeLookup
        );
    }

    public function testEmptyContainer(): void
    {
        $activityContext = $this->Converter->getContextFor($this->Container, $this->getDefaultAccount());

        $this->assertEquals($this->getDefaultAccount(), $activityContext->getAccount());

        $this->assertEquals($this->getDefaultAccount(), $activityContext->getSport()->getAccount());
        $this->assertNull($activityContext->getActivity()->getType());
        $this->assertNull($activityContext->getRoute());
        $this->assertNull($activityContext->getTrackdata());
        $this->assertNull($activityContext->getSwimdata());
        $this->assertNull($activityContext->getHrv());
        $this->assertNull($activityContext->getRaceResult());
        $this->assertEmpty($activityContext->getActivity()->getEquipment());
    }

    public function testThatSportTypeAndEquipmentCanBeGuessedByName(): void
    {
        $this->Container->Metadata->setSportName('Running');
        $this->Container->Metadata->setTypeName('Fartlek');
        $this->Container->Metadata->addEquipment('singlet');

        $activityContext = $this->Converter->getContextFor($this->Container, $this->getDefaultAccount());

        $this->assertEquals($this->getDefaultAccountsRunningSport(), $activityContext->getSport());
        $this->assertInstanceOf(Type::class, $activityContext->getActivity()->getType());
        $this->assertSame('Fartlek', $activityContext->getActivity()->getType()->getName());
        $this->assertCount(1, $activityContext->getActivity()->getEquipment());
        $this->assertEquals('singlet', $activityContext->getActivity()->getEquipment()[0]?->getName());
    }

    public function testThatSportsDefaultTypeIsUsed(): void
    {
        $this->Container->Metadata->setSportName('Running');

        $defaultType = $this->getEntityManager()->getRepository(Type::class)
            ->findOneBy([
                'name' => 'Fartlek',
            ]);
        $this->assertInstanceOf(Type::class, $defaultType);

        $this->getDefaultAccountsRunningSport()->setDefaultType($defaultType);

        $activityContext = $this->Converter->getContextFor($this->Container, $this->getDefaultAccount());

        $this->assertEquals($this->getDefaultAccountsRunningSport(), $activityContext->getSport());
        $this->assertInstanceOf(Type::class, $activityContext->getActivity()->getType());
        $this->assertSame('Fartlek', $activityContext->getActivity()->getType()->getName());
    }

    public function testThatSwimmingCanBeGuessedByName(): void
    {
        $this->Container->Metadata->setSportName('Swimming');
        $this->Container->Metadata->setTypeName('bathtub party');
        $this->Container->Metadata->addEquipment('rubber duck');

        $activityContext = $this->Converter->getContextFor($this->Container, $this->getDefaultAccount());

        $this->assertSame('Swimming', $activityContext->getSport()->getName());

        $this->assertNull($activityContext->getActivity()->getType());
        $this->assertEmpty($activityContext->getActivity()->getEquipment());
    }

    public function testThatLatitudesAndLongitudesAreTreatedFine(): void
    {
        $this->Container->ContinuousData->Latitude = [49.78, 49.79, 49.80];
        $this->Container->ContinuousData->Longitude = [7.77, 7.77, 7.77];

        $activityContext = $this->Converter->getContextFor($this->Container, $this->getDefaultAccount());

        $this->assertInstanceOf(Route::class, $activityContext->getRoute());
        $this->assertNotEmpty($activityContext->getRoute()->getGeohashes());
        $this->assertEquals($this->Container->ContinuousData->Latitude, $activityContext->getRoute()->getLatitudes());
        $this->assertEquals($this->Container->ContinuousData->Longitude, $activityContext->getRoute()->getLongitudes());
    }

    public function testThatBarometricAltitudeDataIsStoredAsOriginalOnly(): void
    {
        $this->Container->ContinuousData->IsAltitudeDataBarometric = true;
        $this->Container->ContinuousData->Altitude = [117, 117, 119, 124, 123, 120];

        $activityContext = $this->Converter->getContextFor($this->Container, $this->getDefaultAccount());

        $this->assertInstanceOf(Route::class, $activityContext->getRoute());
        $this->assertEquals($this->Container->ContinuousData->Altitude, $activityContext->getRoute()->getElevationsOriginal());
        $this->assertNull($activityContext->getRoute()->getElevationsCorrected());
        $this->assertTrue($activityContext->getRoute()->getAltitudeBarometric());
    }

    public function testThatAltitudeBarometricFlagIsTransferred(): void
    {
        $this->Container->ContinuousData->IsAltitudeDataBarometric = true;
        $this->Container->ContinuousData->Altitude = [117, 118];

        $activityContext = $this->Converter->getContextFor($this->Container, $this->getDefaultAccount());
        $this->assertTrue($activityContext->getRoute()?->getAltitudeBarometric());
    }

    public function testThatRRIntervalsAreConverted(): void
    {
        $this->Container->RRIntervals = [731, 746, 740, 752];

        $activityContext = $this->Converter->getContextFor($this->Container, $this->getDefaultAccount());

        $this->assertEquals($this->Container->RRIntervals, $activityContext->getHrv()?->getData());
    }

    public function testDistanceRounding(): void
    {
        $this->Container->ContinuousData->Distance = [0.12345678, 0.98765432];

        $activityContext = $this->Converter->getContextFor($this->Container, $this->getDefaultAccount());

        $this->assertEquals([0.12346, 0.98765], $activityContext->getTrackdata()?->getDistance());
    }

    public function testThatMissingTimestampFallsBackToNow(): void
    {
        $this->Container->Metadata->setSportName('Running');

        $activity = $this->Converter->getContextFor($this->Container, $this->getDefaultAccount())->getActivity();

        $this->assertSame($this->clock->now()->getTimestamp(), $activity->getTime());
        $this->assertNull($activity->getTimezoneOffset());

        $this->clock->sleep(3600);
        $this->Container->Metadata->setTimestamp(null, 120);
        $nextActivity = $this->Converter->getContextFor($this->Container, $this->getDefaultAccount())->getActivity();

        $this->assertSame($activity->getTime() + 3600, $nextActivity->getTime());
        $this->assertSame(120, $nextActivity->getTimezoneOffset());
    }

    public function testThatExplicitTimestampAndTimezoneOffsetArePreserved(): void
    {
        $this->Container->Metadata->setTimestamp(946684800, -300);

        $activity = $this->Converter->getContextFor($this->Container, $this->getDefaultAccount())->getActivity();

        $this->assertSame(946684800, $activity->getTime());
        $this->assertSame(-300, $activity->getTimezoneOffset());
    }

    public function testThatZeroTimestampIsNotReplacedByNow(): void
    {
        $this->Container->Metadata->setTimestamp(0, 0);

        $activity = $this->Converter->getContextFor($this->Container, $this->getDefaultAccount())->getActivity();

        $this->assertSame(0, $activity->getTime());
        $this->assertSame(0, $activity->getTimezoneOffset());
    }

    public function testThatSwimmingDataIsConverted(): void
    {
        $this->Container->ActivityData->PoolLength = 2500;
        $this->Container->ContinuousData->Strokes = [20, 22];
        $this->Container->ContinuousData->StrokeType = [0, 1];

        $swimdata = $this->Converter->getContextFor($this->Container, $this->getDefaultAccount())->getSwimdata();

        $this->assertSame(2500, $swimdata?->getPoolLength());
        $this->assertSame([20, 22], $swimdata->getStroke());
        $this->assertSame([0, 1], $swimdata->getStroketype());
    }

    #[TestWith(['Morning run', 'Morning run'])]
    #[TestWith([' FTP Test ', 'FTP Test'])]
    #[TestWith(['0', '0'])]
    #[TestWith(['', 'Houyet Running'])]
    #[TestWith([' ', 'Houyet Running'])]
    public function testThatPlaceAndSportAreOnlyUsedAsTitleWithoutDescription(string $description, string $title): void
    {
        $this->placeLookup->method('findNearest')->willReturnMap([[50.18, 5.01, 'Houyet']]);
        $this->Container->Metadata->setSportName('Running');
        $this->Container->Metadata->setDescription($description);
        $this->Container->ContinuousData->Latitude = [null, 0.0, 50.18, 50.30];
        $this->Container->ContinuousData->Longitude = [null, 0.0, 5.01, 5.10];

        $this->assertSame($title, $this->Converter->getActivityFor($this->Container, $this->getDefaultAccount())->getTitle());
    }

    /**
     * @param list<float|null> $latitudes
     * @param list<float|null> $longitudes
     */
    #[TestWith([[], []])]
    #[TestWith([[null, 0.0], [null, 0.0]])]
    #[TestWith([[-48.88], [-123.39]])]
    public function testThatTitleIsTheSportWithoutKnownPlace(array $latitudes, array $longitudes): void
    {
        $this->Container->Metadata->setSportName('Running');
        $this->Container->Metadata->setUploadedFilename('watch.fit');
        $this->Container->ContinuousData->Latitude = $latitudes;
        $this->Container->ContinuousData->Longitude = $longitudes;

        $activity = $this->Converter->getActivityFor($this->Container, $this->getDefaultAccount());

        $this->assertSame('Running', $activity->getTitle());
        $this->assertSame('watch.fit', $activity->getFileName());
    }

    public function testThatAccountWithoutSportCannotImport(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('has no sport configured');

        $this->Converter->getActivityFor($this->Container, $this->getEmptyAccount());
    }

    #[TestWith([null, null])]
    #[TestWith([512, EnergySource::Device])]
    public function testThatEnergyFromTheFileIsMarkedAsDeviceValue(?int $energy, ?EnergySource $expected): void
    {
        $this->Container->ActivityData->EnergyConsumption = $energy;

        $activity = $this->Converter->getContextFor($this->Container, $this->getDefaultAccount())->getActivity();

        $this->assertSame($energy, $activity->getKcal());
        $this->assertSame($expected, $activity->getKcalSource());
    }
}
