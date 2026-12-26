<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Activity\AccountActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityDataview;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationNotFoundException;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\DbalActivityPresentationDataProvider;
use Runalyze\Bundle\CoreBundle\Component\Activity\EquipmentDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\TagDetails;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\Activity\ActivityPresentationContextFactory;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('requiresSqlite')]
final class DbalActivityPresentationDataProviderTest extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $this->connection->executeStatement('CREATE TABLE custom_training (id INTEGER, accountid INTEGER, sportid INTEGER, typeid INTEGER, routeid INTEGER, time INTEGER, s INTEGER, distance REAL, title TEXT, temperature INTEGER)');
        $this->connection->executeStatement('CREATE TABLE custom_trackdata (activityid INTEGER, accountid INTEGER, time TEXT, distance TEXT)');
        $this->connection->executeStatement('CREATE TABLE custom_swimdata (activityid INTEGER, accountid INTEGER)');
        $this->connection->executeStatement('CREATE TABLE custom_hrv (activityid INTEGER, accountid INTEGER, data TEXT)');
        $this->connection->executeStatement('CREATE TABLE custom_route (id INTEGER, accountid INTEGER, name TEXT)');
        $this->connection->executeStatement('CREATE TABLE custom_raceresult (id INTEGER, activity_id INTEGER, accountid INTEGER, name TEXT)');
        $this->connection->executeStatement('CREATE TABLE custom_sport (id INTEGER, accountid INTEGER, name TEXT)');
        $this->connection->executeStatement('CREATE TABLE custom_type (id INTEGER, accountid INTEGER, name TEXT)');
        $this->connection->executeStatement("INSERT INTO custom_training VALUES (42, 10, 1, 3, 5, 1700000000, 1200, 2.0, 'Morning', 20), (43, 20, 2, 4, 5, 1700000000, 1200, 3.0, 'Other', 20)");
        $this->connection->executeStatement("INSERT INTO custom_trackdata VALUES (42, 10, '0|600|1200', '0|1|2'), (43, 10, '0|300', '0|1')");
        $this->connection->executeStatement("INSERT INTO custom_hrv VALUES (42, 10, '500|510|520'), (43, 10, '500|510')");
        $this->connection->executeStatement("INSERT INTO custom_route VALUES (5, 10, 'Owner route')");
        $this->connection->executeStatement("INSERT INTO custom_raceresult VALUES (7, 42, 10, 'Owner race'), (8, 43, 10, 'Foreign race')");
        $this->connection->executeStatement("INSERT INTO custom_sport VALUES (1, 10, 'Running'), (2, 20, 'Cycling')");
        $this->connection->executeStatement("INSERT INTO custom_type VALUES (3, 10, 'Race'), (4, 20, 'Easy')");
    }

    protected function tearDown(): void
    {
        $this->connection->close();
    }

    public function testPresentationFactoryLoadsAccountScopedRowsAndPreferences(): void
    {
        $translator = new FakeTranslator();
        $owner = $this->account(10);
        $viewer = $this->account(20);
        $ownerConfiguration = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
            'general.TEMPERATURE_UNIT' => '°F',
            'activity-view.TRAINING_DECIMALS' => '2',
            'privacy.TRAINING_MAP_PUBLIC_MODE' => 'race',
        ]);
        $viewerConfiguration = new RunalyzeConfigurationList($translator);
        $configurationManager = $this->createStub(ConfigurationManager::class);
        $configurationManager->method('getList')->willReturnMap([
            [$owner, $ownerConfiguration],
            [$viewer, $viewerConfiguration],
        ]);
        $factory = new ActivityPresentationContextFactory($this->connection, $configurationManager, $translator, 'custom_');

        $ownerContext = $factory->create(42, $owner, isShared: true);
        $viewerContext = $factory->create(43, $viewer, isShared: true);

        $this->assertSame(ActivityPresentationContext::class, $ownerContext::class);
        $this->assertSame(ActivityDataview::class, $ownerContext->dataview()::class);
        $this->assertSame($ownerConfiguration, $ownerContext->configuration());
        $this->assertSame($viewerConfiguration, $viewerContext->configuration());
        $this->assertSame(10, $ownerContext->accountId());
        $this->assertSame(42, $ownerContext->activity()->id());
        $this->assertSame('Race: Morning', $ownerContext->titleWithComment());
        $this->assertSame('Running', $ownerContext->sport()->name);
        $this->assertTrue($ownerContext->hasTrackdata());
        $this->assertSame(3, $ownerContext->trackdata()->num());
        $this->assertTrue($ownerContext->hasHRV());
        $this->assertTrue($ownerContext->hasRoute());
        $this->assertSame('Owner route', $ownerContext->route()->name());
        $this->assertTrue($ownerContext->hasRaceResult());
        $this->assertSame('Owner race', $ownerContext->raceResult()->name);
        $this->assertFalse($ownerContext->hideMap());
        $this->assertSame("1.24\u{A0}mi", $ownerContext->dataview()->distance());
        $this->assertEqualsWithDelta(68.0, $ownerContext->dataview()->temperature()->valueInPreferredUnit(), PHP_FLOAT_EPSILON);

        $this->assertSame(20, $viewerContext->accountId());
        $this->assertSame(43, $viewerContext->activity()->id());
        $this->assertSame('Easy: Other', $viewerContext->titleWithComment());
        $this->assertSame('Cycling', $viewerContext->sport()->name);
        $this->assertFalse($viewerContext->hasTrackdata());
        $this->assertFalse($viewerContext->hasHRV());
        $this->assertFalse($viewerContext->hasRoute());
        $this->assertFalse($viewerContext->hasRaceResult());
        $this->assertTrue($viewerContext->swimdata()->isEmpty());
        $this->assertStringEndsWith("\u{A0}km", $viewerContext->dataview()->distance());
        $this->assertSame("1.24\u{A0}mi", $ownerContext->dataview()->distance());
    }

    public function testExplicitContextUsesTheSameProviderAndSettingsForAllPresentationData(): void
    {
        $translator = new FakeTranslator();
        $configuration = new RunalyzeConfigurationList($translator, [
            'general.DISTANCE_UNIT_SYSTEM' => 'imperial',
            'activity-view.TRAINING_DECIMALS' => '2',
            'activity-view.TRAINING_PLOT_PRECISION' => '50m',
            'activity-view.TRAINING_PLOT_XAXIS_TIME' => 'true',
            'activity-view.GMAP_PATH_PRECISION' => '2',
            'privacy.TRAINING_MAP_PUBLIC_MODE' => 'never',
        ]);
        $provider = new DbalActivityPresentationDataProvider($this->connection, 10, 'custom_', $translator, $configuration);
        $settings = new AccountActivityViewSettings($configuration);
        $context = new ActivityPresentationContext(42, 10, $translator, $provider, $settings, new DateTimeZone('UTC'), isShared: true);

        $this->assertSame($configuration, $context->configuration());
        $this->assertSame($settings, $context->viewSettings());
        $this->assertSame('Race: Morning', $context->titleWithComment());
        $this->assertSame("1.24\u{A0}mi", $context->dataview()->distance());
        $this->assertSame('50m', $context->activityPlotSettings()->getPlotPrecision()->valueAsString());
        $this->assertTrue($context->activityPlotSettings()->usesTimeAsXAxis());
        $this->assertSame('2', $context->activityMapSettings()->routePrecision->valueAsString());
        $this->assertTrue($context->activityMapSettings()->distanceUnit->isImperial());
        $this->assertTrue($context->hideMap());

        $copy = clone $context;

        $this->assertSame($configuration, $copy->configuration());
        $this->assertSame($settings, $copy->viewSettings());
        $this->assertNotSame($context->activity(), $copy->activity());
        $this->assertNotSame($context->trackdata(), $copy->trackdata());
        $this->assertSame($context->titleWithComment(), $copy->titleWithComment());

        $copy->activity()->set(ActivityDetails::DISTANCE, 4.0);

        $this->assertSame("2.49\u{A0}mi", $copy->dataview()->distance());
        $this->assertSame("1.24\u{A0}mi", $context->dataview()->distance());
    }

    public function testEquipmentAndTagsAreScopedToTheActivityOwner(): void
    {
        $this->connection->executeStatement('CREATE TABLE custom_equipment_type (id INTEGER, accountid INTEGER, name TEXT)');
        $this->connection->executeStatement('CREATE TABLE custom_equipment (id INTEGER, accountid INTEGER, typeid INTEGER, name TEXT)');
        $this->connection->executeStatement('CREATE TABLE custom_activity_equipment (activityid INTEGER, equipmentid INTEGER)');
        $this->connection->executeStatement('CREATE TABLE custom_tag (id INTEGER, accountid INTEGER, tag TEXT)');
        $this->connection->executeStatement('CREATE TABLE custom_activity_tag (activityid INTEGER, tagid INTEGER)');
        $this->connection->executeStatement("INSERT INTO custom_equipment_type VALUES (11, 10, 'Shoes'), (12, 20, 'Bike')");
        $this->connection->executeStatement("INSERT INTO custom_equipment VALUES (21, 10, 11, 'Road <2026>'), (22, 20, 12, 'Private bike'), (23, 10, 12, 'Wrong type'), (24, 10, 99, 'Missing type'), (25, 10, 11, 'Trail')");
        $this->connection->executeStatement('INSERT INTO custom_activity_equipment VALUES (42, 25), (42, 21), (42, 22), (42, 23), (42, 24), (42, 999), (43, 21), (43, 22)');
        $this->connection->executeStatement("INSERT INTO custom_tag VALUES (31, 10, 'Run & walk'), (32, 20, 'Private tag'), (33, 10, 'Trail')");
        $this->connection->executeStatement('INSERT INTO custom_activity_tag VALUES (42, 33), (42, 31), (42, 32), (42, 999), (43, 31), (43, 32)');

        $ownerProvider = $this->provider(10);
        $viewerProvider = $this->provider(20);
        $translator = new FakeTranslator();
        $ownerContext = new ActivityPresentationContext(42, 10, $translator, $ownerProvider, new AccountActivityViewSettings(new RunalyzeConfigurationList($translator)), new DateTimeZone('UTC'));
        $viewerContext = new ActivityPresentationContext(43, 20, $translator, $viewerProvider, new AccountActivityViewSettings(new RunalyzeConfigurationList($translator)), new DateTimeZone('UTC'), isShared: true);

        $this->assertSame([21, 25], array_map(static fn (EquipmentDetails $equipment): ?int => $equipment->id, $ownerContext->equipment()));
        $this->assertSame('Road <2026>', $ownerContext->equipment()[0]->name);
        $this->assertSame('Shoes', $ownerContext->equipmentTypeName(11));
        $this->assertSame('', $ownerContext->equipmentTypeName(12));
        $this->assertSame(['Run & walk', 'Trail'], array_map(static fn (TagDetails $tag): string => $tag->name, $ownerContext->tags()));
        $this->assertSame([22], array_map(static fn (EquipmentDetails $equipment): ?int => $equipment->id, $viewerContext->equipment()));
        $this->assertSame('Bike', $viewerContext->equipmentTypeName(12));
        $this->assertSame(['Private tag'], array_map(static fn (TagDetails $tag): string => $tag->name, $viewerContext->tags()));
        $this->assertSame([], $ownerProvider->equipmentForActivity(43));
        $this->assertSame([], $ownerProvider->tagForActivity(43));
        $this->assertSame([], $viewerProvider->equipmentForActivity(42));
        $this->assertSame([], $viewerProvider->tagForActivity(42));
    }

    public function testMissingOptionalPresentationDataUsesTheDocumentedEmptyValues(): void
    {
        $this->connection->executeStatement('CREATE TABLE custom_equipment_type (id INTEGER, accountid INTEGER, name TEXT)');
        $provider = $this->provider(10);

        $this->assertSame(10, $provider->accountId());
        $this->assertTrue($provider->trackdata(999)->isEmpty());
        $this->assertTrue($provider->swimdata(999)->isEmpty());
        $this->assertTrue($provider->hrv(999)->isEmpty());
        $this->assertNull($provider->raceResult(999));
        $this->assertNull($provider->route(999));
        $this->assertNull($provider->sport(999)->id);
        $this->assertNull($provider->type(999)->id);
        $this->assertSame('', $provider->equipmentTypeName(999));
    }

    public function testProviderReadsUpdatedActivityDataWithoutPersistentCache(): void
    {
        $owner = $this->provider(10);
        $viewer = $this->provider(20);

        $this->assertEqualsWithDelta(2.0, $owner->activity(42)->distance(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(3.0, $viewer->activity(43)->distance(), PHP_FLOAT_EPSILON);

        $this->connection->executeStatement('UPDATE custom_training SET distance = 4.5 WHERE id = 42 AND accountid = 10');

        $this->assertEqualsWithDelta(4.5, $owner->activity(42)->distance(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(3.0, $viewer->activity(43)->distance(), PHP_FLOAT_EPSILON);
    }

    public function testProviderRejectsAnActivityOfAnotherAccount(): void
    {
        $provider = $this->provider(20);

        $this->expectException(ActivityPresentationNotFoundException::class);
        $provider->activity(42);
    }

    public function testProviderRejectsAnUnknownActivity(): void
    {
        $provider = $this->provider(10);

        $this->expectException(ActivityPresentationNotFoundException::class);
        $provider->activity(999);
    }

    public function testContextRejectsAProviderForAnotherAccount(): void
    {
        $translator = new FakeTranslator();

        $this->expectException(InvalidArgumentException::class);
        new ActivityPresentationContext(42, 10, $translator, $this->provider(20), new AccountActivityViewSettings(new RunalyzeConfigurationList($translator)), new DateTimeZone('UTC'));
    }

    public function testFactoryRejectsAnAccountWithoutAnId(): void
    {
        $factory = new ActivityPresentationContextFactory($this->connection, $this->createStub(ConfigurationManager::class), new FakeTranslator(), 'custom_');

        $this->expectException(InvalidArgumentException::class);
        $factory->create(42, new Account(1_700_000_000));
    }

    private function account(int $id): Account
    {
        $account = new Account(1_700_000_000);
        new ReflectionProperty(Account::class, 'id')->setValue($account, $id);

        return $account;
    }

    private function provider(int $accountId): DbalActivityPresentationDataProvider
    {
        $translator = new FakeTranslator();

        return new DbalActivityPresentationDataProvider($this->connection, $accountId, 'custom_', $translator, new RunalyzeConfigurationList($translator));
    }
}
