<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Security;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetKey;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Conf;
use Runalyze\Bundle\CoreBundle\Entity\Dataset;
use Runalyze\Bundle\CoreBundle\Entity\Equipment;
use Runalyze\Bundle\CoreBundle\Entity\EquipmentType;
use Runalyze\Bundle\CoreBundle\Entity\Plugin;
use Runalyze\Bundle\CoreBundle\Entity\Raceresult;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Tag;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Entity\Type;
use Runalyze\Bundle\CoreBundle\Repository\ConfRepository;
use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
use Runalyze\Bundle\CoreBundle\Services\PluginDiscovery;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;

#[Group('requiresKernel')]
#[Group('requiresClient')]
#[Group('requiresDoctrine')]
#[Group('dependsOnOldDatabase')]
final class UserTextEscapingTest extends AbstractFixturesAwareWebTestCase
{
    /**
     * The longest text that fits into the abbreviation of an activity type.
     */
    private const string MARKUP = '<zz">';

    private const string ESCAPED_MARKUP = '&lt;zz&quot;&gt;';

    private const array DISPLAYED_TEXTS = [
        'account', 'background', 'city', 'creator', 'details', 'equipment', 'equipmentNotes', 'equipmentType',
        'notes', 'partner', 'race', 'sport', 'style', 'tag', 'title', 'type',
    ];

    private Connection $sqlConnection;

    private string $databasePrefix;

    private Account $account;

    private Sport $sport;

    private Type $type;

    private Tag $tag;

    private EquipmentType $equipmentType;

    private Equipment $equipment;

    private Training $activity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->databasePrefix = (string) self::getContainer()->getParameter('database_prefix.unittest');
        $this->sqlConnection = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->account = $this->registerUniqueAccount()
            ->setName(self::MARKUP . 'account');

        $this->createActivity();
        $this->activateAllDatasetColumns();
        $this->installAllPlugins();
        $this->storeSettings();
        $this->sqlConnection->beginTransaction();
        $this->copyAccountForSqlQueries();
        $this->loginClient($this->Client, $this->account, 'default');
    }

    protected function tearDown(): void
    {
        $this->sqlConnection->rollBack();
        self::getContainer()->get(LegacyCache::class)->clearAccount($this->idOf($this->account));

        parent::tearDown();
    }

    public function testTextsOfTheUserAreEscapedOnAllPages(): void
    {
        $pagesWithMarkup = [];
        $displayedTexts = [];

        foreach ($this->urls() as $url) {
            $this->Client->request('GET', $url);
            $this->assertStatusCode(200, $this->Client);
            $content = (string) $this->Client->getResponse()
                ->getContent();

            if (preg_match('/.{0,60}(?:<zz|zz">).{0,20}/s', $content, $match) === 1) {
                $pagesWithMarkup[$url] = $match[0];
            }

            foreach (self::DISPLAYED_TEXTS as $text) {
                if (str_contains($content, self::ESCAPED_MARKUP . $text)) {
                    $displayedTexts[$text] = $text;
                }
            }
        }

        sort($displayedTexts);

        $this->assertSame([], $pagesWithMarkup);
        $this->assertSame(self::DISPLAYED_TEXTS, $displayedTexts);
    }

    /**
     * @return iterable<string>
     */
    private function urls(): iterable
    {
        $activityUrl = '/activity/' . $this->activity->getId();
        $sharedUrl = '/shared/' . base_convert((string) $this->activity->getId(), 10, 35);
        $athleteUrl = '/athlete/' . $this->account->getUsername();
        $sportId = $this->sport->getId();

        yield '/dashboard';
        yield '/dashboard?id=' . $this->activity->getId();
        yield '/databrowser';
        yield from [$activityUrl, $activityUrl . '/edit', '/activity/new'];

        foreach (['vo2max-info', 'splits-info', 'elevation-info', 'time-series-info', 'sub-segments-info', 'climb-score'] as $window) {
            yield $activityUrl . '/' . $window;
        }

        yield from [$sharedUrl, $sharedUrl . '?mode=iframe', $athleteUrl, $athleteUrl . '/feed'];
        yield from ['/call/window.plotSumData.php?type=month', '/call/window.plotSumData.php?type=month&group=types&sport=' . $sportId];
        yield from ['/my/search?get=true', '/my/tools/anova', '/my/tools/trend-analysis', '/my/tools/vo2max-analysis', '/my/tools/poster'];
        yield from ['/my/raceresult/' . $this->activity->getId(), '/my/raceresult/performance-chart'];

        yield '/my/equipment/overview';
        yield '/my/equipment/' . $this->equipment->getId() . '/edit';
        yield '/my/equipment/category/' . $this->equipmentType->getId() . '/table';
        yield '/my/equipment/category/' . $this->equipmentType->getId() . '/edit';

        yield from ['/settings', '/settings/account', '/settings/dataset', '/settings/sport', '/settings/tags'];
        yield '/settings/sport/' . $sportId . '/edit';
        yield '/settings/sport/type/' . $this->type->getId() . '/edit';
        yield '/settings/tags/' . $this->tag->getId() . '/edit';

        yield '/plugin/RunalyzePluginStat_Strecken/window.routenet.php';

        foreach ($this->getEntityManager()->getRepository(Plugin::class)->findBy([
            'account' => $this->account,
        ]) as $plugin) {
            yield '/my/plugin/' . $plugin->getId();
            yield '/my/plugin/' . $plugin->getId() . '?sport=' . $sportId . '&jahr=' . date('Y');
            yield '/call/call.Plugin.config.php?id=' . $plugin->getId();
        }
    }

    private function createActivity(): void
    {
        $entityManager = $this->getEntityManager();
        $this->sport = $this->findSportOf($this->account, InternalSport::Running)
            ->setName(self::MARKUP . 'sport');
        $this->type = new Type()
            ->setAccount($this->account)
            ->setSport($this->sport)
            ->setName(self::MARKUP . 'type')
            ->setAbbr(self::MARKUP);
        $equipmentType = $entityManager->getRepository(EquipmentType::class)
            ->findOneBy([
                'account' => $this->account,
            ]);
        $this->assertInstanceOf(EquipmentType::class, $equipmentType);
        $this->equipmentType = $equipmentType->setName(self::MARKUP . 'equipmentType');
        $this->equipment = new Equipment()
            ->setAccount($this->account)
            ->setType($this->equipmentType)
            ->setName(self::MARKUP . 'equipment')
            ->setNotes(self::MARKUP . 'equipmentNotes');
        $this->tag = new Tag()
            ->setAccount($this->account)
            ->setTag(self::MARKUP . 'tag');
        $route = new Route()
            ->setAccount($this->account)
            ->setName(self::MARKUP . 'city')
            ->setCities(self::MARKUP . 'city - ' . self::MARKUP . 'city')
            ->setLatitudesAndLongitudes([49.44, 49.45, 49.46], [7.75, 7.76, 7.77])
            ->setElevationsOriginal([200, 250, 230]);
        $this->activity = new Training()
            ->setAccount($this->account)
            ->setSport($this->sport)
            ->setType($this->type)
            ->setTime(time())
            ->setS(3600.0)
            ->setDistance(10.0)
            ->setPulseAvg(150)
            ->setElevation(50)
            ->setPublic(true)
            ->setTitle(self::MARKUP . 'title')
            ->setNotes(self::MARKUP . 'notes')
            ->setPartner(self::MARKUP . 'partner')
            ->setRouteName(self::MARKUP . 'city')
            ->setCreator(self::MARKUP . 'creator')
            ->setCreatorDetails(self::MARKUP . 'details');
        $this->activity->setRoute($route);
        $this->activity->addEquipment($this->equipment);
        $this->activity->addTag($this->tag);

        foreach ([$this->type, $this->equipment, $this->tag, $route, $this->activity] as $entity) {
            $entityManager->persist($entity);
        }

        $entityManager->flush();
        $entityManager->persist(
            new Raceresult()
                ->setAccount($this->account)
                ->setActivity($this->activity)
                ->setName(self::MARKUP . 'race')
                ->setOfficialDistance(10.0)
                ->setOfficialTime(3600.0)
        );
        $entityManager->flush();
    }

    private function activateAllDatasetColumns(): void
    {
        $entityManager = $this->getEntityManager();

        foreach ($entityManager->getRepository(Dataset::class)->findAllFor($this->account) as $dataset) {
            $entityManager->remove($dataset);
        }

        $entityManager->flush();

        foreach (DatasetKey::cases() as $position => $key) {
            $entityManager->persist(
                new Dataset()
                    ->setAccount($this->account)
                    ->setKeyId($key->value)
                    ->setPosition($position)
                    ->setStyle(self::MARKUP . 'style')
            );
        }

        $entityManager->flush();
    }

    private function installAllPlugins(): void
    {
        $entityManager = $this->getEntityManager();
        $repository = $entityManager->getRepository(Plugin::class);

        foreach (self::getContainer()->get(PluginDiscovery::class)->findAvailablePluginKeys() as $key) {
            if ($repository->findForAccountAndKey($this->account, $key) instanceof Plugin) {
                continue;
            }

            $entityManager->persist(
                new Plugin()
                    ->setAccount($this->account)
                    ->setKey($key)
                    ->setType(str_starts_with($key, 'RunalyzePluginPanel') ? 'panel' : 'stat')
                    ->setActive(1)
                    ->setOrder(99)
            );
        }

        $entityManager->flush();
    }

    private function storeSettings(): void
    {
        $repository = $this->getEntityManager()
            ->getRepository(Conf::class);
        $this->assertInstanceOf(ConfRepository::class, $repository);
        $repository->updateOrInsert($this->account, 'design', 'DESIGN_BG_FILE', self::MARKUP . 'background');
        $repository->updateOrInsert($this->account, 'privacy', 'TRAINING_LIST_PUBLIC', 'true');
    }

    /**
     * Entities are stored in SQLite, but some pages read the same tables with SQL from another database.
     */
    private function copyAccountForSqlQueries(): void
    {
        $connection = $this->getEntityManager()
            ->getConnection();
        $accountId = $this->idOf($this->account);
        $tables = array_fill_keys(
            ['sport', 'type', 'equipment_type', 'equipment', 'tag', 'route', 'training', 'raceresult', 'dataset', 'plugin', 'conf'],
            [
                'accountid' => $accountId,
            ]
        );
        $tables['activity_equipment'] = [
            'activityid' => $this->idOf($this->activity),
        ];
        $tables['activity_tag'] = [
            'activityid' => $this->idOf($this->activity),
        ];

        // Sports and equipment types reference each other.
        $this->sqlConnection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');

        foreach ([
            'account' => [
                'id' => $accountId,
            ],
            ...$tables,
        ] as $table => $criteria) {
            $column = array_key_first($criteria);
            $rows = $connection->fetchAllAssociative(
                'SELECT * FROM ' . $this->databasePrefix . $table . ' WHERE ' . $column . ' = ?',
                [$criteria[$column]]
            );

            foreach ($rows as $row) {
                $columns = array_map($this->sqlConnection->quoteSingleIdentifier(...), array_keys($row));
                $this->sqlConnection->executeStatement(
                    'REPLACE INTO ' . $this->databasePrefix . $table . ' (' . implode(', ', $columns) . ')
                    VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')',
                    array_values($row)
                );
            }
        }

        $this->sqlConnection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
    }
}
