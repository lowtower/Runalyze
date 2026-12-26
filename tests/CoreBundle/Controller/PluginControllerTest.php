<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller;

use DateTimeImmutable;
use DateTimeZone;
use Runalyze\AgeGrade\Lookup;
use Runalyze\AgeGrade\Table\FemaleTable;
use Runalyze\Bundle\CoreBundle\Component\Account\Gender;
use Runalyze\Bundle\CoreBundle\Component\Account\TimezoneIds;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherCondition;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetKey;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Conf;
use Runalyze\Bundle\CoreBundle\Entity\Dataset;
use Runalyze\Bundle\CoreBundle\Entity\Equipment;
use Runalyze\Bundle\CoreBundle\Entity\EquipmentType;
use Runalyze\Bundle\CoreBundle\Entity\Plugin;
use Runalyze\Bundle\CoreBundle\Entity\PluginConf;
use Runalyze\Bundle\CoreBundle\Entity\Raceresult;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Tag;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Entity\Type;
use Runalyze\Bundle\CoreBundle\Services\PluginInstallationManager;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Runalyze\Plugins\Statistics\Wettkampf\RaceStatisticsPresenter;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\Process\Process;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class PluginControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Account = $this->registerUniqueAccount();

        ob_start();
    }

    protected function tearDown(): void
    {
        gc_collect_cycles();

        ob_end_clean();

        parent::tearDown();
    }

    private function request(string $method, string $uri): void
    {
        $this->Client->request($method, $uri);
    }

    /**
     * @param array<string, string> $data
     */
    private function postWithToken(string $uri, array $data = [], bool $xhr = false): Crawler
    {
        $data['_token'] = (string) $this->Client->request('GET', '/settings/account')
            ->filter('meta[name="runalyze-panel-write-token"]')
            ->attr('content');

        return $xhr ? $this->Client->xmlHttpRequest('POST', $uri, $data) : $this->Client->request('POST', $uri, $data);
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testPluginWritesRejectGetRequestsAndInvalidTokens(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $repository = $this->getEntityManager()->getRepository(Plugin::class);
        $plugin = $repository->findForAccountAndKey($this->Account, 'RunalyzePluginStat_Trainingszeiten');
        $panel = $repository->findForAccountAndKey($this->Account, 'RunalyzePluginPanel_Rechenspiele');
        $this->assertInstanceOf(Plugin::class, $plugin);
        $this->assertInstanceOf(Plugin::class, $panel);
        $install = '/call/call.Plugin.install.php?key=RunalyzePluginStat_MonthlyStats';

        $this->request('GET', $install);
        $this->assertStatusCode(405, $this->Client);

        foreach ([$plugin, $panel] as $installation) {
            $url = '/call/call.Plugin.config.php?id=' . $installation->getId() . '&active=0';
            $state = $installation->getActive();

            $page = $this->Client->request('GET', $url);
            $this->assertStatusCode(200, $this->Client);
            $this->assertCount(1, $page->filter('form input[name="_token"]'));
            $this->assertCount(1, $page->filter('button[data-runalyze-post-url$="active=0"][data-target="ajax"][data-csrf-token]'));

            foreach ([$install, $url] as $uri) {
                $this->Client->request('POST', $uri, [
                    'edit' => 'true',
                ]);
                $this->assertStatusCode(403, $this->Client);
                $this->Client->request('POST', $uri, [
                    'edit' => 'true',
                    '_token' => 'invalid',
                ]);
                $this->assertStatusCode(403, $this->Client);
            }

            $this->assertSame($state, $this->findFresh(Plugin::class, $this->idOf($installation))?->getActive());
        }

        $this->assertNull($repository->findForAccountAndKey($this->Account, 'RunalyzePluginStat_MonthlyStats'));
    }

    public function testPluginInstallActionRequiresAuthentication(): void
    {
        $this->request('POST', '/call/call.Plugin.install.php?key=SomethingIrrelevant');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testMonthlyStatisticsCanBeInstalledConfiguredAndReloaded(): void
    {
        $key = 'RunalyzePluginStat_MonthlyStats';
        $overview = '/settings?key=config_tab_plugins&external=true';
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->request('GET', $overview);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('key=' . $key, (string) $this->Client->getResponse()->getContent());

        $this->postWithToken('/call/call.Plugin.install.php?key=' . $key);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('successfully installed', (string) $this->Client->getResponse()->getContent());

        $plugin = $this->getEntityManager()->getRepository(Plugin::class)->findOneBy([
            'account' => $this->Account,
            'key' => $key,
        ]);
        $this->assertInstanceOf(Plugin::class, $plugin);
        $this->assertSame(Plugin::TYPE_STAT, $plugin->getType());
        $id = $this->idOf($plugin);
        $configuration = '/call/call.Plugin.config.php?id=' . $id;

        $this->request('GET', $overview);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('plugin_modus_' . $id, (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('href="call/call.Plugin.config.php?id=' . $id . '"', (string) $this->Client->getResponse()->getContent());

        $this->postWithToken($configuration . '&active=0');
        $this->assertStatusCode(200, $this->Client);
        $html = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('There are no settings.', $html);
        $this->assertStringContainsString('Activate plugin', $html);
        $this->assertStringContainsString('<template data-runalyze-command="reload-content"></template>', $html);
        $this->assertStringNotContainsString('Runalyze.reload', $html);

        foreach (['99', 'abc'] as $invalidState) {
            $this->postWithToken($configuration . '&active=' . $invalidState);
            $this->assertStatusCode(400, $this->Client);
        }

        $this->postWithToken($configuration . '&active=2');
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Deactivate plugin', (string) $this->Client->getResponse()->getContent());

        $this->request('GET', '/dashboard?pluginid=' . $id);
        $this->assertStatusCode(200, $this->Client);
        $html = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('Miscellaneous', $html);
        $this->assertStringContainsString('monthly-statistics-table', $html);

        $this->Client->xmlHttpRequest('GET', '/my/plugin/' . $id . '?sport=all&dat=n');
        $this->assertStatusCode(200, $this->Client);
        $html = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('monthly-statistics-table', $html);
        $this->assertStringContainsString('target="statistics-inner"', $html);
        $this->assertStringNotContainsString('<!DOCTYPE html>', $html);

        $this->Client->xmlHttpRequest('GET', '/my/plugin/' . $id . '?sport[]=all');
        $this->assertStatusCode(400, $this->Client);

        $this->loginClient($this->Client, $this->registerUniqueAccount(), 'default');
        $this->Client->xmlHttpRequest('GET', '/my/plugin/' . $id);
        $this->assertStatusCode(200, $this->Client);
        $html = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('The plugin could not be found.', $html);
        $this->assertStringNotContainsString('monthly-statistics-table', $html);
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testConfigurableStatisticsExposeSettingsFromInstallationAndAdministration(): void
    {
        $key = 'RunalyzePluginStat_Trainingszeiten';
        $entityManager = $this->getEntityManager();
        $repository = $entityManager->getRepository(Plugin::class);
        $criteria = [
            'account' => $this->Account,
            'key' => $key,
        ];
        $existing = $repository->findOneBy($criteria);
        $this->assertInstanceOf(Plugin::class, $existing);
        $entityManager->remove($existing);
        $entityManager->flush();

        $this->loginClient($this->Client, $this->Account, 'default');
        $confirmation = $this->postWithToken('/call/call.Plugin.install.php?key=' . $key);
        $this->assertStatusCode(200, $this->Client);

        $installed = $repository->findOneBy($criteria);
        $this->assertInstanceOf(Plugin::class, $installed);
        $this->assertSame(Plugin::TYPE_STAT, $installed->getType());
        $id = $this->idOf($installed);
        $href = 'call/call.Plugin.config.php?id=' . $id;
        $link = 'a.window[data-size="small"][href="' . $href . '"]';
        $this->assertCount(1, $confirmation->filter($link));

        $overview = $this->Client->request('GET', '/settings?key=config_tab_plugins&external=true');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $overview->filter('tr[id="' . $id . '_tr"] ' . $link));

        $configuration = $this->Client->request('GET', '/' . $href);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $configuration->filter('input[name="show_extreme_times"]'));
    }

    public function testPluginInstallActionRejectsAnUnrecognizedKey(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->postWithToken('/call/call.Plugin.install.php?key=ThisPluginDirectoryDoesNotExist');

        $this->assertStatusCode(404, $this->Client);
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testTrainingPartnersFiltersAndRendersAnExistingInstallation(): void
    {
        $entityManager = $this->getEntityManager();
        $otherAccount = $this->registerUniqueAccount();
        $account = $this->findExisting(Account::class, $this->idOf($this->Account));

        $plugin = $this->findPluginOf($account, 'RunalyzePluginStat_Trainingspartner');
        $this->assertSame(Plugin::TYPE_STAT, $plugin->getType());

        $sports = $entityManager->getRepository(Sport::class);
        $running = $sports->findOneBy([
            'account' => $account,
            'internalSportId' => InternalSport::Running->value,
        ]);
        $cycling = $sports->findOneBy([
            'account' => $account,
            'internalSportId' => InternalSport::Cycling->value,
        ]);
        $otherSport = $sports->findOneBy([
            'account' => $otherAccount,
            'internalSportId' => InternalSport::Running->value,
        ]);
        $this->assertInstanceOf(Sport::class, $running);
        $this->assertInstanceOf(Sport::class, $cycling);
        $this->assertInstanceOf(Sport::class, $otherSport);

        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $year = (int) $now->format('Y');
        $january = $now->setDate($year, 1, 1)->setTime(0, 0)->getTimestamp();
        $nextJanuary = $now->setDate($year + 1, 1, 1)->setTime(0, 0)->getTimestamp();
        $name = 'Chris & <Pat>';
        foreach ([
            [$account, $running, $january, ' Alice, ' . $name . ', 123'],
            [$account, $running, $january + 1, 'Alice'],
            [$account, $running, $january + 2, null],
            [$account, $running, $january + 3, ''],
            [$account, $cycling, $january + 4, 'Cycling partner'],
            [$account, $running, $january - 1, 'Previous year'],
            [$account, $running, $nextJanuary, 'Next year'],
            [$otherAccount, $otherSport, $january + 5, 'Other account partner'],
        ] as [$owner, $sport, $time, $partner]) {
            $entityManager->persist(new Training()
                ->setAccount($owner)
                ->setSport($sport)
                ->setTime($time)
                ->setS(3600)
                ->setPartner($partner));
        }

        $entityManager->flush();

        $id = $this->idOf($plugin);
        $runningId = $this->idOf($running);
        $this->loginClient($this->Client, $account, 'default');
        $this->request('GET', '/dashboard?pluginid=' . $id);
        $this->assertStatusCode(200, $this->Client);
        $html = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('Training partner: ' . $year, $html);
        $this->assertStringContainsString('Cycling partner', $html);
        $this->assertStringNotContainsString('Other account partner', $html);

        $page = $this->Client->xmlHttpRequest('GET', '/my/plugin/' . $id . '?sport=' . $runningId . '&jahr=' . $year);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Training partner: ' . $running->getName() . ', ' . $year, $page->filter('.panel-heading h1')->text());
        $rows = $page->filter('.statistics-container tbody tr');
        $this->assertCount(2, $rows);
        $this->assertSame('2x', $rows->eq(0)->filter('td')->first()->text());
        $this->assertSame('Alice', $rows->eq(0)->filter('a')->text());
        $this->assertSame('1x', $rows->eq(1)->filter('td')->first()->text());
        $this->assertEqualsCanonicalizing([$name, '123'], $rows->eq(1)->filter('a')->each(static fn ($link): string => $link->text()));
        $link = $rows->eq(1)->selectLink($name)->getNode(0);
        $this->assertInstanceOf(\DOMElement::class, $link);
        $this->assertSame('big', $link->getAttribute('data-size'));
        $uri = $link->getAttribute('href');
        $this->assertSame('/my/search', parse_url($uri, PHP_URL_PATH));
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $this->assertSame([
            'get' => 'true',
            'partner' => $name,
            'opt' => [
                'partner' => 'like',
            ],
        ], $query);
        $this->assertSame(['4x', '2x', '50'], $page->filter('.statistics-container p strong')->each(static fn ($node): string => $node->text()));
        $this->assertSame([$running->getName(), (string) $year], $page->filter('.panel-menu li.active a')->each(static fn ($node): string => $node->text()));

        $this->Client->xmlHttpRequest('GET', '/my/plugin/' . $id . '?sport=' . $runningId . '&jahr=-1');
        $this->assertStatusCode(200, $this->Client);
        $html = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('Previous year', $html);
        $this->assertStringContainsString('Next year', $html);

        $this->Client->xmlHttpRequest('GET', '/my/plugin/' . $id . '?sport=' . $runningId . '&jahr=' . ($year - 2));
        $this->assertStatusCode(200, $this->Client);
        $html = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('You have only trained on your own.', $html);
        $this->assertStringContainsString('<strong>0x</strong>', $html);
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testTagStatisticsLoadsAnExistingSelectionAndValidatesChanges(): void
    {
        $entityManager = $this->getEntityManager();
        $otherAccount = $this->registerUniqueAccount();
        $account = $this->findExisting(Account::class, $this->idOf($this->Account));
        $plugin = $this->findPluginOf($account, 'RunalyzePluginStat_Tag');
        $running = $this->findSportOf($account, InternalSport::Running);
        $cycling = $this->findSportOf($account, InternalSport::Cycling);
        $otherSport = $this->findSportOf($otherAccount, InternalSport::Running);

        $trail = new Tag()->setAccount($account)->setTag('Trail & <Hill>');
        $intervals = new Tag()->setAccount($account)->setTag('Intervals');
        $foreign = new Tag()->setAccount($otherAccount)->setTag('Foreign tag');
        $entityManager->persist($trail);
        $entityManager->persist($intervals);
        $entityManager->persist($foreign);
        $entityManager->flush();

        $configuration = new PluginConf()->setPlugin($plugin)->setConfig('tag')->setValue((string) $trail->getId());
        $entityManager->persist($configuration);
        foreach ([
            [$account, $running, '2024-02-02', $trail],
            [$account, $running, '2025-10-03', $trail],
            [$account, $running, '2025-10-04', $trail],
            [$account, $cycling, '2025-10-05', $trail],
            [$account, $running, '2025-10-06', $foreign],
            [$otherAccount, $otherSport, '2025-10-07', $trail],
        ] as [$owner, $sport, $date, $tag]) {
            $entityManager->persist(new Training()
                ->setAccount($owner)
                ->setSport($sport)
                ->setTime(strtotime($date . ' 12:00:00 UTC'))
                ->setS(3600)
                ->addTag($tag));
        }

        $entityManager->flush();
        $id = $this->idOf($plugin);
        $display = '/my/plugin/' . $id;
        $config = '/call/call.Plugin.config.php?id=' . $id;
        $settings = $entityManager->getRepository(PluginConf::class);
        $savedTag = static fn (): string => $settings->findValuesForPlugins([$id])[$id]['tag'];
        $this->loginClient($this->Client, $account, 'default');
        $dashboard = $this->Client->request('GET', '/dashboard?pluginid=' . $id);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Tag analysis: ' . $running->getName(), (string) $this->Client->getResponse()->getContent());
        $rows = $dashboard->filter('.statistics-container tbody tr');
        $this->assertCount(2, $rows);
        $this->assertSame('2025', $rows->eq(0)->filter('td')->eq(0)->text());
        $this->assertSame('2x', $rows->eq(0)->filter('td')->eq(10)->text());
        $this->assertSame('2024', $rows->eq(1)->filter('td')->eq(0)->text());
        $this->assertSame('1x', $rows->eq(1)->filter('td')->eq(2)->text());
        $this->assertSame('Tag: Trail & <Hill>', $dashboard->filter('.statistics-container p')->text());

        $filtered = $this->Client->xmlHttpRequest('GET', $display . '?sport=-1&jahr=2025');
        $this->assertStatusCode(200, $this->Client);
        $rows = $filtered->filter('.statistics-container tbody tr');
        $this->assertCount(1, $rows);
        $this->assertSame('3x', $rows->filter('td')->eq(10)->text());

        $tagLink = $filtered->filter('.panel-menu')->selectLink('Intervals');
        $this->assertSame('statistics-inner', $tagLink->attr('target'));
        $changed = $this->Client->xmlHttpRequest('GET', (string) $tagLink->attr('href'));
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('No activities found.', $changed->filter('.statistics-container tbody td')->text());
        $this->assertSame('Intervals', $changed->filter('.panel-menu li.active a')->first()->text());
        $this->assertSame((string) $intervals->getId(), $savedTag());

        foreach (['dat=' . $foreign->getId(), 'dat[]=1', 'dat=invalid'] as $query) {
            $this->Client->xmlHttpRequest('GET', $display . '?' . $query);
            $this->assertStatusCode(200, $this->Client);
            $this->assertSame((string) $intervals->getId(), $savedTag());
        }

        $options = $this->postWithToken($config . '&active=0', xhr: true);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Activate plugin', $options->filter('.panel-content')->text());
        $this->assertSame(['Intervals', 'Trail & <Hill>'], $options->filter('select[name=tag] option')->each(static fn ($option): string => $option->text()));
        $this->assertSame((string) $intervals->getId(), $options->filter('select[name=tag] option[selected]')->attr('value'));
        $this->assertCount(1, $options->filter('template[data-runalyze-command="reload-content"]'));

        $this->postWithToken($config, [
            'edit' => 'true',
            'tag' => (string) $foreign->getId(),
        ], true);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame((string) $intervals->getId(), $savedTag());

        $this->postWithToken($config, [
            'edit' => 'true',
            'tag' => (string) $trail->getId(),
        ], true);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame((string) $trail->getId(), $savedTag());
        $this->assertStringContainsString('<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="' . $id . '"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('<template data-runalyze-command="reload-content"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('Runalyze.reload', (string) $this->Client->getResponse()->getContent());

        $options = $this->Client->xmlHttpRequest('GET', $config);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $options->filter('template[data-runalyze-command^="reload-"]'));
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testTagStatisticsSavesTheFirstSelection(): void
    {
        $entityManager = $this->getEntityManager();
        $plugin = $this->findPluginOf($this->Account, 'RunalyzePluginStat_Tag');
        $this->loginClient($this->Client, $this->Account, 'default');
        $display = '/my/plugin/' . $plugin->getId();

        $page = $this->Client->xmlHttpRequest('GET', $display);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Please choose a tag.', $page->filter('.statistics-container .warning')->text());
        $this->assertCount(1, $page->filter('.panel-menu .with-submenu'));

        $tag = new Tag()->setAccount($this->Account)->setTag('Intervals');
        $entityManager->persist($tag);
        $entityManager->flush();

        $this->Client->xmlHttpRequest('GET', $display . '?dat=' . $tag->getId());
        $this->assertStatusCode(200, $this->Client);
        $settings = $entityManager->getRepository(PluginConf::class)->findBy([
            'plugin' => $plugin,
            'config' => 'tag',
        ]);
        $this->assertCount(1, $settings);
        $this->assertSame((string) $tag->getId(), $settings[0]->getValue());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testElevationStatisticsUsesActivityTotalsAndRanksRoutesAcrossPeriods(): void
    {
        $entityManager = $this->getEntityManager();
        $otherAccount = $this->registerUniqueAccount();
        $account = $this->findExisting(Account::class, $this->idOf($this->Account));
        $plugin = $this->findPluginOf($account, 'RunalyzePluginStat_Hoehenmeter');
        $running = $this->findSportOf($account, InternalSport::Running);
        $cycling = $this->findSportOf($account, InternalSport::Cycling);
        $otherSport = $this->findSportOf($otherAccount, InternalSport::Running);

        $steep = new Route()->setAccount($account)->setName('Short & <Steep>')->setDistance(2.0)->setAltitudeBarometric(true);
        $highest = new Route()->setAccount($account)->setName('Long climb')->setDistance(20.0)->setAltitudeBarometric(true);
        $zeroDistance = new Route()->setAccount($account)->setName('Zero distance')->setAltitudeBarometric(true);
        $entityManager->persist($steep);
        $entityManager->persist($highest);
        $entityManager->persist($zeroDistance);

        $steep->setElevation(300);
        $highest->setElevation(1000);
        $zeroDistance->setElevation(250);

        foreach ([
            [$account, $running, '2025-01-05 23:30:00', 100, $steep, 'Hill & <repeat>', 12.5],
            [$account, $running, '2025-01-06 12:00:00', 400, $highest, null, 11.0],
            [$account, $running, '2025-01-07 12:00:00', 175, $zeroDistance, null, null],
            [$account, $running, '2025-01-08 12:00:00', 75, null, 'Manual climb', 19.9],
            [$account, $running, '2024-12-31 23:59:59', 50, null, null, null],
            [$account, $cycling, '2025-01-09 12:00:00', 600, null, 'Cycling climb', 18.0],
            [$otherAccount, $otherSport, '2025-01-10 12:00:00', 900, null, 'Other account climb', 80.0],
            [$account, $running, '2025-01-11 12:00:00', 0, null, 'Flat session', 99.9],
        ] as [$owner, $sport, $time, $meters, $route, $title, $score]) {
            $activity = new Training()
                ->setAccount($owner)
                ->setSport($sport)
                ->setTime(strtotime($time . ' UTC'))
                ->setS(3600)
                ->setElevation($meters)
                ->setRoute($route)
                ->setTitle($title);
            $entityManager->persist($activity);
            $activity->setClimbScore($score);
        }

        $entityManager->flush();
        $this->loginClient($this->Client, $account, 'default');
        $id = $this->idOf($plugin);
        $display = '/my/plugin/' . $id;
        $page = $this->Client->request('GET', '/dashboard?pluginid=' . $id);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Elevation: ' . $running->getName() . ', All years', (string) $this->Client->getResponse()->getContent());

        $monthly = $page->filter('.statistics-container > table tbody tr');
        $this->assertCount(2, $monthly);
        $january = $monthly->eq(1)->filter('td')->eq(1)->filter('a');
        $this->assertSame("750\u{00a0}m", $january->text());
        $this->assertSame("750\u{00a0}m", $monthly->eq(1)->filter('td')->last()->text());
        parse_str((string) parse_url((string) $january->attr('href'), PHP_URL_QUERY), $search);
        $this->assertSame('01.01.2025', $search['date-from']);
        $this->assertSame('31.01.2025', $search['date-to']);
        $this->assertSame('elevation', $search['search-sort-by']);

        $highestRow = $page->filter('#elevation-ranking-elevation tbody tr')->first();
        $this->assertSame('Long climb', $highestRow->filter('td')->eq(2)->text());
        $this->assertStringContainsString("1.000\u{00a0}m", $highestRow->filter('td')->eq(3)->text());
        $steepestRow = $page->filter('#elevation-ranking-grade tbody tr')->first();
        $this->assertSame('Short & <Steep> (Hill & <repeat>)', $steepestRow->filter('td')->eq(2)->text());
        $this->assertStringContainsString("15\u{00a0}%", $steepestRow->filter('td')->eq(3)->text());
        $weekLink = $steepestRow->filter('a[rel=week-link]');
        $this->assertSame('05.01.2025', $weekLink->text());
        $this->assertSame('data-browser-inner', $weekLink->attr('target'));
        $this->assertCount(1, $steepestRow->filter('a[rel=week-link][data-runalyze-restart-pace]'));
        $this->assertNull($weekLink->attr('onclick'));
        parse_str((string) parse_url((string) $weekLink->attr('href'), PHP_URL_QUERY), $week);
        $this->assertSame((string) strtotime('2024-12-30 UTC'), $week['start']);
        $this->assertSame((string) strtotime('2025-01-05 23:59:59 UTC'), $week['end']);
        $scoreRow = $page->filter('#elevation-ranking-cs tbody tr')->first();
        $this->assertSame('Manual climb', $scoreRow->filter('td')->eq(2)->text());
        $this->assertSame('–', $scoreRow->filter('td')->eq(3)->text());
        $this->assertSame('19.9', $scoreRow->filter('td')->eq(4)->text());
        $this->assertStringEndsWith('/climb-score', (string) $scoreRow->filter('a.window')->attr('href'));

        $filtered = $this->Client->xmlHttpRequest('GET', $display . '?sport=-1&jahr=2025');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $filtered->filter('.statistics-container > table'));
        $this->assertCount(5, $filtered->filter('#elevation-ranking-elevation tbody tr'));
        $this->assertStringContainsString('Cycling climb', $filtered->filter('#elevation-rankings')->text());
        $this->assertStringNotContainsString('Other account climb', $filtered->filter('#elevation-rankings')->text());
        $this->assertStringNotContainsString('Flat session', $filtered->filter('#elevation-rankings')->text());

        $lastSixMonths = $this->Client->xmlHttpRequest('GET', $display . '?sport=-1&jahr=6');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Elevation: Last 6 months', $lastSixMonths->filter('.panel-heading h1')->text());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testElevationStatisticsRendersEmptyStatesAndTheAccountsUnits(): void
    {
        $entityManager = $this->getEntityManager();
        $plugin = $this->findPluginOf($this->Account, 'RunalyzePluginStat_Hoehenmeter');

        $sports = $entityManager->getRepository(Sport::class);
        $running = $sports->findInternalIdFor(InternalSport::Running, $this->Account);
        $cycling = $sports->findInternalIdFor(InternalSport::Cycling, $this->Account);
        $this->assertInstanceOf(Sport::class, $running);
        $this->assertInstanceOf(Sport::class, $cycling);
        $entityManager->persist(new Conf()->setAccount($this->Account)->setCategory('general')->setKey('DISTANCE_UNIT_SYSTEM')->setValue('imperial'));
        $entityManager->persist(new Training()->setAccount($this->Account)->setSport($running)->setTime(strtotime('2025-06-01 UTC'))->setS(3600)->setElevation(100));
        $entityManager->flush();

        $this->loginClient($this->Client, $this->Account, 'default');
        $display = '/my/plugin/' . $plugin->getId();

        $empty = $this->Client->xmlHttpRequest('GET', $display . '?sport=' . $cycling->getId());
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(4, $empty->filter('.statistics-container tbody em'));
        $this->assertSame('No routes found.', $empty->filter('.statistics-container > table tbody em')->text());

        $imperial = $this->Client->xmlHttpRequest('GET', $display . '?sport=-1');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame("328\u{00a0}ft", $imperial->filter('.statistics-container > table tbody a')->text());
        $this->assertSame('unlabeled', $imperial->filter('#elevation-ranking-elevation tbody td')->eq(2)->text());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testRecordStatisticsRanksEachSportAndTotalsConfiguredRunningDistance(): void
    {
        $entityManager = $this->getEntityManager();
        $otherAccount = $this->registerUniqueAccount();
        $account = $this->findExisting(Account::class, $this->idOf($this->Account));
        $plugin = $this->findPluginOf($account, 'RunalyzePluginStat_Rekorde');
        $running = $this->findSportOf($account, InternalSport::Running);
        $cycling = $this->findSportOf($account, InternalSport::Cycling);
        $otherSport = $this->findSportOf($otherAccount, InternalSport::Running);

        $year = (int) gmdate('Y');
        $activities = array_map(static fn (array $row): Training => new Training()
            ->setAccount($row[0])
            ->setSport($row[1])
            ->setTime(new DateTimeImmutable($row[2] . ' 12:00:00 UTC')->getTimestamp())
            ->setDistance($row[3])
            ->setS($row[4]), [
                'longer_fast' => [$account, $running, $year . '-01-05', 10.0, 2400],
                'shorter_fast' => [$account, $running, $year . '-01-06', 5.0, 1200],
                'longest' => [$account, $running, $year . '-01-07', 18.0, 7200],
                'duration_only' => [$account, $running, $year . '-01-08', 0.0, 1800],
                'cycling' => [$account, $cycling, $year . '-01-09', 50.0, 6000],
                'previous_year' => [$account, $running, ($year - 1) . '-12-31', 40.0, 7200],
                'other_account' => [$otherAccount, $otherSport, $year . '-01-09', 100.0, 3600],
            ]);

        foreach ($activities as $activity) {
            $entityManager->persist($activity);
        }

        $entityManager->flush();

        $this->loginClient($this->Client, $account, 'default');
        $id = $this->idOf($plugin);
        $view = $this->Client->request('GET', '/dashboard?pluginid=' . $id);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Records: ' . $year, $view->filter('#statistics-inner .panel-heading h1')->text());
        $tables = $view->filter('.statistics-container table');
        $this->assertSame(
            ['Fastest activities', 'Longest activities', 'Most kilometers'],
            $tables->filter('thead th')->each(static fn ($node): string => $node->text())
        );
        $fastest = $tables->eq(0)->filter('tbody tr')->first()->filter('a.training');
        $this->assertSame(
            array_map(static fn (string $key): string => (string) $activities[$key]->getId(), ['longer_fast', 'shorter_fast', 'longest']),
            $fastest->each(static fn ($node): ?string => $node->attr('rel'))
        );
        $this->assertSame('4:00/km', $fastest->first()->text());
        $this->assertSame('/activity/' . $activities['longer_fast']->getId(), $fastest->first()->attr('href'));
        $cyclingRecord = $tables->eq(0)->filter('tbody tr')->eq(1)->filter('a.training');
        $this->assertSame((string) $activities['cycling']->getId(), $cyclingRecord->attr('rel'));
        $this->assertSame("30,0\u{00a0}km/h", $cyclingRecord->text());

        $longest = $tables->eq(1)->filter('tbody tr')->first()->filter('a.training');
        $this->assertSame((string) $activities['longest']->getId(), $longest->first()->attr('rel'));
        $this->assertSame('30:00', $longest->last()->text());
        $this->assertCount(0, $tables->filter('a[rel=year-link]'));
        $this->assertSame("33,000\u{00a0}km", $tables->filter('a[rel=month-link]')->first()->text());

        $allYears = $view->filter('.panel-menu')->selectLink('All years');
        $this->assertSame('statistics-inner', $allYears->attr('target'));
        $all = $this->Client->xmlHttpRequest('GET', (string) $allYears->attr('href'));
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame("40,000\u{00a0}km", $all->filter('.statistics-container a[rel=year-link]')->first()->text());
        $this->assertCount(0, $all->filter('.statistics-container .training[rel="' . $activities['other_account']->getId() . '"]'));

        $empty = $this->Client->xmlHttpRequest('GET', '/my/plugin/' . $id . '?jahr=' . ($year - 2));
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(3, $empty->filter('.statistics-container tbody em'));
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testRecordStatisticsGroupsSundayWeeksAcrossNewYear(): void
    {
        $entityManager = $this->getEntityManager();
        $plugin = $this->findPluginOf($this->Account, 'RunalyzePluginStat_Rekorde');
        $sports = $entityManager->getRepository(Sport::class);
        $running = $sports->findInternalIdFor(InternalSport::Running, $this->Account);
        $cycling = $sports->findInternalIdFor(InternalSport::Cycling, $this->Account);
        $this->assertInstanceOf(Sport::class, $running);
        $this->assertInstanceOf(Sport::class, $cycling);
        $entityManager->persist(new Conf()->setAccount($this->Account)->setCategory('general')->setKey('WEEK_START')->setValue('0'));

        $runningSport = $entityManager->getRepository(Conf::class)->findOneBy([
            'account' => $this->Account,
            'category' => 'general',
            'key' => 'RUNNINGSPORT',
        ]);
        $this->assertInstanceOf(Conf::class, $runningSport);
        $runningSport->setValue((string) $cycling->getId());

        foreach ([
            [$cycling, '2024-12-28 23:59:59', 6.0],
            [$cycling, '2024-12-29 00:00:00', 10.0],
            [$cycling, '2025-01-01 00:00:00', 11.0],
            [$running, '2025-01-01 12:00:00', 28.0],
        ] as [$sport, $time, $distance]) {
            $entityManager->persist(new Training()
                ->setAccount($this->Account)
                ->setSport($sport)
                ->setTime(strtotime($time . ' UTC'))
                ->setDistance($distance)
                ->setS(3600));
        }

        $entityManager->flush();

        $this->loginClient($this->Client, $this->Account, 'default');
        $display = '/my/plugin/' . $plugin->getId();
        $allYears = $this->Client->xmlHttpRequest('GET', $display . '?jahr=-1');
        $this->assertStatusCode(200, $this->Client);
        $week = $allYears->filter('.statistics-container a[rel=week-link]')->first();
        $this->assertSame("21,000\u{00a0}km", $week->text());
        $this->assertSame('Week 1 2025', $week->closest('span')?->attr('title'));
        $this->assertSame('data-browser-inner', $week->attr('target'));
        $this->assertCount(1, $week->filter('a[data-runalyze-restart-pace]'));
        $this->assertNull($week->attr('onclick'));
        parse_str((string) parse_url((string) $week->attr('href'), PHP_URL_QUERY), $weekBounds);
        $this->assertSame((string) strtotime('2024-12-29 UTC'), $weekBounds['start']);
        $this->assertSame((string) strtotime('2025-01-04 23:59:59 UTC'), $weekBounds['end']);

        $calendarYear = $this->Client->xmlHttpRequest('GET', $display . '?jahr=2025');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame("11,000\u{00a0}km", $calendarYear->filter('.statistics-container a[rel=week-link]')->text());
        $this->assertCount(0, $calendarYear->filter('.statistics-container a[rel=year-link]'));
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testTrainingTimesRendersTheChartsAndPersistsTheNightlyActivitiesSetting(): void
    {
        $entityManager = $this->getEntityManager();
        $otherAccount = $this->registerUniqueAccount();
        $account = $this->findExisting(Account::class, $this->idOf($this->Account));
        $plugin = $this->findPluginOf($account, 'RunalyzePluginStat_Trainingszeiten');
        $running = $this->findSportOf($account, InternalSport::Running);
        $cycling = $this->findSportOf($account, InternalSport::Cycling);
        $otherSport = $this->findSportOf($otherAccount, InternalSport::Running);
        $cycling->setShort(true);
        $cycling->setName('Ride & <Hill>');

        foreach ([
            [$account, $running, '2025-01-06 23:30:00', 3600],
            [$account, $running, '2025-01-07 00:00:45', 1800],
            [$account, $running, '2025-01-08 02:00:00', 1800],
            [$account, $cycling, '2025-01-08 02:10:00', 900],
            [$account, $running, '2024-12-31 01:00:00', 3600],
            [$otherAccount, $otherSport, '2025-01-08 03:15:00', 3600],
        ] as [$owner, $sport, $startsAt, $duration]) {
            $entityManager->persist(new Training()
                ->setAccount($owner)
                ->setSport($sport)
                ->setTime(strtotime($startsAt . ' UTC'))
                ->setS($duration));
        }

        $entityManager->flush();
        $id = $this->idOf($plugin);
        $this->loginClient($this->Client, $account, 'default');
        $dashboard = $this->Client->request('GET', '/dashboard?pluginid=' . $id . '&jahr=2025');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Training times: 2025', $dashboard->filter('#statistics-inner .panel-heading h1')->text());
        $this->assertCount(2, $dashboard->filter('#daytime, #weekday'));
        $daytime = $this->chartData($dashboard, 'daytime');
        $weekday = $this->chartData($dashboard, 'weekday');
        $runningHours = $daytime[$running->getName()];
        $this->assertSame([0, 0.5], $runningHours[0]);
        $this->assertSame([23, 0.5], $runningHours[23]);
        $this->assertEqualsWithDelta(1.5, array_sum(array_column($runningHours, 1)), PHP_FLOAT_EPSILON);
        $this->assertSame([[0, 1.0], [1, 0.5], [2, 0.5]], array_slice($weekday[$running->getName()], 0, 3));
        $this->assertSame([2, 0.25], $daytime['Ride & <Hill>'][2]);
        $this->assertSame(['23:30', '02:00'], $dashboard->filter('.statistics-container tbody td.b')->each(static fn ($node): string => $node->text()));
        $this->assertCount(1, $dashboard->filter('.statistics-container tbody tr'));
        $this->assertSame('most extreme', $dashboard->filter('.statistics-container p.text em')->text());
        $weekLink = $dashboard->filter('.statistics-container a[rel=week-link]')->first();
        $this->assertSame('data-browser-inner', $weekLink->attr('target'));
        $this->assertCount(1, $weekLink->filter('a[data-runalyze-restart-pace]'));
        $this->assertNull($weekLink->attr('onclick'));

        $display = '/my/plugin/' . $id . '?jahr=2025&sport=' . $cycling->getId();
        $shortSport = $this->Client->xmlHttpRequest('GET', $display);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('02:10', $shortSport->filter('.statistics-container tbody td.b')->text());
        $this->assertCount(1, $this->chartData($shortSport, 'daytime'));

        $config = '/call/call.Plugin.config.php?id=' . $id;
        $configuration = $this->Client->xmlHttpRequest('GET', $config);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $configuration->filter('input[name=show_extreme_times][checked]'));
        $this->postWithToken($config, [
            'edit' => 'true',
        ], true);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="' . $id . '"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('<template data-runalyze-command="reload-content"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('Runalyze.reload', (string) $this->Client->getResponse()->getContent());
        $settings = $entityManager->getRepository(PluginConf::class);
        $this->assertSame('0', $settings->findValuesForPlugins([$id])[$id]['show_extreme_times']);

        $withoutNightList = $this->Client->xmlHttpRequest('GET', $display);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $withoutNightList->filter('.statistics-container table'));
        $this->assertCount(1, $withoutNightList->filter('#daytime[data-runalyze-chart]'));
        $this->postWithToken($config, [
            'edit' => 'true',
            'show_extreme_times' => '1',
        ], true);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('1', $settings->findValuesForPlugins([$id])[$id]['show_extreme_times']);

        $empty = $this->Client->xmlHttpRequest('GET', '/my/plugin/' . $id . '?jahr=2023');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $empty->filter('.statistics-container table'));
        $this->assertSame(2, substr_count((string) $this->Client->getResponse()->getContent(), 'No data available.'));
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testAnalysisUsesExistingSettingsAndAggregatesAccountActivities(): void
    {
        $entityManager = $this->getEntityManager();
        $otherAccount = $this->registerUniqueAccount();
        $account = $this->findExisting(Account::class, $this->idOf($this->Account));
        $plugin = $this->findPluginOf($account, 'RunalyzePluginStat_Analyse');
        $running = $this->findSportOf($account, InternalSport::Running);
        $cycling = $this->findSportOf($account, InternalSport::Cycling);
        $otherRunning = $this->findSportOf($otherAccount, InternalSport::Running);
        $type = new Type()->setAccount($account)->setSport($running)->setName('Run & <fast>')->setAbbr('Fast')->setHrAvg(80);
        $entityManager->persist($type);
        $entityManager->persist(new Conf()->setAccount($account)->setCategory('data')->setKey('HF_MAX')->setValue('200'));
        foreach ([
            'lowest_pacegroup' => '435',
            'lowest_pulsegroup' => '68',
            'pulsegroup_step' => '6',
        ] as $key => $value) {
            $entityManager->persist(new PluginConf()->setPlugin($plugin)->setConfig($key)->setValue($value));
        }

        foreach ([
            [$account, $running, '2024-12-31 23:59:59', 600, 2, 0, null],
            [$account, $running, '2025-01-01 00:00:00', 600, 2, 150, $type],
            [$account, $running, '2025-01-31 23:59:59', 900, 2, 130, null],
            [$account, $running, '2025-02-01 00:00:00', 420, 1, 150, $type],
            [$account, $cycling, '2025-01-31 04:15:00', 800, 10, 140, null],
            [$account, $cycling, '2025-01-31 05:15:00', 1000, 10, 150, null],
            [$otherAccount, $otherRunning, '2025-01-31 03:15:00', 3000, 10, 175, null],
        ] as [$owner, $sport, $startsAt, $duration, $distance, $heartRate, $activityType]) {
            $entityManager->persist(new Training()
                ->setAccount($owner)
                ->setSport($sport)
                ->setTime(strtotime($startsAt . ' UTC'))
                ->setS($duration)
                ->setDistance($distance)
                ->setPulseAvg($heartRate)
                ->setType($activityType));
        }

        $entityManager->flush();

        $id = $this->idOf($plugin);
        $this->loginClient($this->Client, $account, 'default');
        $dashboard = $this->Client->request('GET', '/dashboard?pluginid=' . $id . '&jahr=2025');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame($running->getName() . ' 2025', $dashboard->filter('#statistics-inner h1')->text());
        $tables = $dashboard->filter('.analysis-table');
        $this->assertSame(['Training types', 'Pace Zones*', 'Heart Rate Zones*'], $tables->filter('th:first-child')->each(static fn ($node): string => $node->text()));
        $this->assertSame('Run & <fast>', $tables->eq(0)->filter('td[title="Run & <fast>"]')->attr('title'));
        $this->assertSame('40.0 %', $tables->eq(0)->filter('td[title="Run & <fast>"] + td span')->text());
        $this->assertSame('width:40%;opacity:0.4;', $tables->eq(0)->filter('td[title="Run & <fast>"] + td .analysis-bar')->attr('style'));
        $this->assertStringContainsString('up to 7:15', $tables->eq(1)->filter('tbody tr')->first()->text());
        $pulseRows = $tables->eq(2)->filter('tbody tr')->each(static fn ($node): array => [
            $node->filter('td')->first()->text(),
            $node->filter('td span')->each(static fn ($cell): string => $cell->text()),
        ]);
        $this->assertContains(['0 to 68 %', ['60.0 %', '46.9 %']], $pulseRows);
        $this->assertContains(['74 to 80 %', ['40.0 %', '100.0 %', '53.1 %']], $pulseRows);

        $display = '/my/plugin/' . $id;
        $distances = $this->Client->xmlHttpRequest('GET', $display . '?jahr=2025&sport=' . $running->getId() . '&dat=km');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame("2\u{00a0}km", $distances->filter('td[title="Run & <fast>"] + td span')->text());
        $this->assertSame('width:50%;opacity:0.5;', $distances->filter('td[title="Run & <fast>"] + td .analysis-bar')->attr('style'));
        $this->assertStringContainsString('dat=km', $distances->selectLink('Year on year')->link()->getUri());
        $cyclingAnalysis = $this->Client->xmlHttpRequest('GET', $distances->selectLink($cycling->getName())->link()->getUri());
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame(
            ['1x, 16:40', '1x, 13:20'],
            $cyclingAnalysis->filter('.analysis-table')->eq(1)->filter('tbody td:nth-child(2) span')->each(static fn ($node): ?string => $node->attr('title'))
        );

        $years = $this->Client->xmlHttpRequest('GET', $display . '?jahr=-1&dat=s');
        $this->assertStatusCode(200, $this->Client);
        $headers = $years->filter('.analysis-table')->first()->filter('thead th');
        $this->assertSame(['2024', '2025'], $headers->slice(1, 2)->each(static fn ($node): string => $node->text()));
        $this->assertSame('10:00', $years->filter('.analysis-table')->first()->filter('tbody tr')->first()->filter('td')->eq(1)->text());

        $config = '/call/call.Plugin.config.php?id=' . $id;
        $configuration = $this->Client->xmlHttpRequest('GET', $config);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('435', $configuration->filter('input[name=lowest_pacegroup]')->attr('value'));
        $this->assertCount(3, $configuration->filter('input[type=checkbox][checked]'));
        $this->postWithToken($config, [
            'edit' => 'true',
            'use_pace' => '1',
            'lowest_pacegroup' => '420',
            'pacegroup_step' => '0',
        ], true);
        $this->assertStatusCode(200, $this->Client);
        $settings = $entityManager->getRepository(PluginConf::class)->findValuesForPlugins([$id])[$id];
        $this->assertSame(['420', '0', '68', '0', '0', '1'], [
            $settings['lowest_pacegroup'], $settings['pacegroup_step'], $settings['lowest_pulsegroup'],
            $settings['use_type'], $settings['use_pulse'], $settings['use_pace'],
        ]);
        $paceOnly = $this->Client->xmlHttpRequest('GET', $display . '?jahr=2025');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Pace Zones*', $paceOnly->filter('.analysis-table th:first-child')->text());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testAnalysisRollingWindowWithHeartRateReserveAndWithoutDistances(): void
    {
        $account = $this->Account->setTimezone(TimezoneIds::UTC);
        $entityManager = $this->getEntityManager();
        $plugin = $this->findPluginOf($account, 'RunalyzePluginStat_Analyse');
        $sport = $this->findSportOf($account, InternalSport::Cycling);
        $sport->setDistances(false);
        foreach ([
            ['data', 'HF_MAX', '200'],
            ['data', 'HF_REST', '50'],
            ['general', 'HEART_RATE_UNIT', 'hfres'],
        ] as [$category, $key, $value]) {
            $entityManager->persist(new Conf()->setAccount($account)->setCategory($category)->setKey($key)->setValue($value));
        }

        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $start = $today->modify('first day of -5 months');
        foreach ([
            [$start, 1200],
            [$start->modify('+1 second'), 900],
            [$today, 600],
        ] as [$date, $duration]) {
            $entityManager->persist(new Training()
                ->setAccount($account)
                ->setSport($sport)
                ->setTime($date->getTimestamp())
                ->setS($duration)
                ->setPulseAvg(155));
        }

        $entityManager->flush();
        $this->loginClient($this->Client, $account, 'default');
        $url = '/my/plugin/' . $plugin->getId() . '?sport=' . $sport->getId();
        $analysis = $this->Client->xmlHttpRequest('GET', $url . '&jahr=6&dat=km');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $analysis->selectLink('by distance'));
        $this->assertCount(2, $analysis->filter('.analysis-table'));
        $pulseTable = $analysis->filter('.analysis-table')->eq(1);
        $this->assertCount(14, $pulseTable->filter('thead th'));
        $this->assertSame($start->format('M'), $pulseTable->filter('thead th')->eq(1)->text());
        $this->assertSame($today->format('M'), $pulseTable->filter('thead th')->eq(6)->text());
        $rows = $pulseTable->filter('tbody tr')->reduce(static fn ($node): bool => $node->filter('td')->first()->text() === '65 to 70 %');
        $this->assertSame('1x, 15:00', $rows->filter('td')->eq(1)->filter('span')->attr('title'));
        $this->assertSame('1x, 10:00', $rows->filter('td')->eq(6)->filter('span')->attr('title'));
        $this->assertSame('2x, 25:00', $rows->filter('td')->last()->filter('span')->attr('title'));

        $empty = $this->Client->xmlHttpRequest('GET', $url . '&jahr=2000&dat=invalid');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame(
            ['No data available.', 'No data available.'],
            $empty->filter('.analysis-table em')->each(static fn ($node): string => $node->text())
        );
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testRouteStatisticsListsOwnedRoutesAndPreservesTheCitySetting(): void
    {
        $entityManager = $this->getEntityManager();
        $other = $this->registerUniqueAccount();
        $account = $this->findExisting(Account::class, $this->idOf($this->Account));
        $plugin = $this->findPluginOf($account, 'RunalyzePluginStat_Strecken');
        $plugin->setActive(Plugin::STATE_ACTIVE);
        $running = $this->findSportOf($account, InternalSport::Running);
        $cycling = $this->findSportOf($account, InternalSport::Cycling);
        $foreignSport = $this->findSportOf($other, InternalSport::Running);
        $route = new Route()->setAccount($account)->setName('City & <Park> - Potsdam');
        $past = new Route()->setAccount($account)->setName('Potsdam - Lake');
        $private = new Route()->setAccount($other)->setName('Private town');
        $entityManager->persist(new Route()->setAccount($account)->setName('Saved town'));
        $entityManager->persist(new Route()->setAccount($account)->setName('Lake - Lake - Lake - Lake'));
        $entityManager->persist(new PluginConf()->setPlugin($plugin)->setConfig('analyze_cities')->setValue('1'));

        foreach ([
            [$account, $running, $route, '2025-01-01 00:00:00', 5.0],
            [$account, $running, $route, '2025-01-02 00:00:00', 7.0],
            [$account, $cycling, $past, '2024-12-31 23:59:59', 30.0],
            [$other, $foreignSport, $private, '2025-01-01 00:00:00', 3.0],
        ] as [$owner, $sport, $course, $date, $distance]) {
            $entityManager->persist($course);
            $entityManager->persist(new Training()->setAccount($owner)->setSport($sport)->setRoute($course)
                ->setTime(strtotime($date . ' UTC'))->setS(1800)->setDistance($distance));
        }

        $entityManager->flush();

        $id = $this->idOf($plugin);
        $this->loginClient($this->Client, $account, 'default');
        $dashboard = $this->Client->request('GET', '/dashboard?pluginid=' . $id . '&jahr=2025&sport=' . $running->getId());
        $this->assertStatusCode(200, $this->Client);
        $tables = $dashboard->filter('#statistics-inner .statistics-container table');
        $this->assertCount(3, $tables);
        $this->assertSame('2x', $tables->first()->filter('tbody td')->eq(0)->text());
        $this->assertSame("12.00\u{00a0}km", $tables->first()->filter('tbody td')->eq(2)->text());
        $search = $tables->first()->selectLink('City & <Park> - Potsdam')->link()->getUri();
        parse_str((string) parse_url($search, PHP_URL_QUERY), $parameters);
        $this->assertSame('City & <Park> - Potsdam', $parameters['route']);
        $this->assertSame(['2x', 'City & <Park>', '2x', 'Potsdam'], $tables->eq(1)->filter('tbody td')->each(static fn ($cell): string => $cell->text()));
        $networkLink = $dashboard->selectLink('Open route network')->link()->getUri();
        $this->assertStringContainsString('/plugin/RunalyzePluginStat_Strecken/window.routenet.php', $networkLink);
        parse_str((string) parse_url($networkLink, PHP_URL_QUERY), $parameters);
        $this->assertSame([
            'sport' => (string) $running->getId(),
            'y' => '2025',
        ], $parameters);

        $display = '/my/plugin/' . $id;
        $all = $this->Client->xmlHttpRequest('GET', $display . '?jahr=-1');
        $this->assertStatusCode(200, $this->Client);
        $places = $all->filter('.statistics-container table')->eq(1)->filter('tbody td')->each(static fn ($cell): string => $cell->text());
        $this->assertSame(['5x', 'Lake', '2x', 'Potsdam', '1x', 'City & <Park>', '1x', 'Saved town'], $places);
        $this->assertStringNotContainsString('Private town', (string) $this->Client->getResponse()->getContent());
        $rare = $all->filter('.statistics-container table')->eq(2);
        $this->assertSame(['City & <Park>', 'Saved town'], $rare->filter('tbody tr')->first()->filter('a')->each(static fn ($link): string => $link->text()));
        $this->assertCount(0, $rare->selectLink('Lake'));
        $this->assertSame('You have visited 4 different places.', $rare->filter('.no-zebra')->text());

        $config = '/call/call.Plugin.config.php?id=' . $id;
        $settings = $this->Client->xmlHttpRequest('GET', $config);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $settings->filter('input[name=analyze_cities][checked]'));
        $this->postWithToken($config, [
            'edit' => 'true',
        ], true);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('0', $entityManager->getRepository(PluginConf::class)->findValuesForPlugins([$id])[$id]['analyze_cities']);
        $routesOnly = $this->Client->xmlHttpRequest('GET', $display . '?jahr=2025');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $routesOnly->filter('.statistics-container table'));
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testRouteNetworkUsesTheOriginalUrlAndFiltersAndDrawsOnlyOwnedTracks(): void
    {
        $entityManager = $this->getEntityManager();
        $other = $this->registerUniqueAccount();
        $account = $this->findExisting(Account::class, $this->idOf($this->Account));
        $running = $this->findSportOf($account, InternalSport::Running);
        $cycling = $this->findSportOf($account, InternalSport::Cycling);
        $foreignSport = $this->findSportOf($other, InternalSport::Running);
        $route = new Route()->setName('Hill <trail>')->setLatitudesAndLongitudes(
            [52.50, 52.5003, 52.5006, 52.5009, 52.5012, 52.5015, 52.5018],
            [13.30, 13.3003, 13.3006, 13.3009, 13.3012, 13.3015, 13.3018]
        );
        $distantRoute = (clone $route)->setLatitudesAndLongitudes(
            [48.10, 48.1003, 48.1006, 48.1009, 48.1012, 48.1015, 48.1018],
            [11.50, 11.5003, 11.5006, 11.5009, 11.5012, 11.5015, 11.5018]
        );
        $entityManager->persist(new Conf()->setAccount($account)->setCategory('activity-view')->setKey('GMAP_PATH_PRECISION')->setValue('1'));
        $entityManager->persist(new Conf()->setAccount($account)->setCategory('activity-view')->setKey('GMAP_PATH_BREAK')->setValue('15'));
        $entityManager->persist(new Conf()->setAccount($account)->setCategory('activity-view')->setKey('TRAINING_MAP_ZOOM_ON_SCROLL')->setValue('true'));

        $activities = [];
        foreach ([
            [$account, $running, $route, '2025-05-01'],
            [$account, $running, $distantRoute, '2025-05-02'],
            [$account, $running, (clone $route)->setName('Last year'), '2024-05-02'],
            [$account, $cycling, (clone $route)->setName('Bike course'), '2025-05-02'],
            [$other, $foreignSport, (clone $route)->setName('Private waypoint'), '2025-05-03'],
            [$account, $running, new Route()->setName('No GPS'), '2025-05-04'],
        ] as [$owner, $sport, $course, $date]) {
            $activity = new Training()->setAccount($owner)->setSport($sport)->setRoute($course)
                ->setTime(strtotime($date . ' UTC'))->setS(1800)->setDistance(5.0);
            $entityManager->persist($course);
            $entityManager->persist($activity);
            $activities[] = $activity;
        }

        $entityManager->flush();
        $runningId = $this->idOf($running);
        $url = '/plugin/RunalyzePluginStat_Strecken/window.routenet.php';
        $this->Client->request('GET', $url);
        $this->assertStatusCode(302, $this->Client);
        $this->loginClient($this->Client, $account, 'default');
        $window = $this->Client->xmlHttpRequest('GET', $url . '?y=2025&posint=2&sport=' . $runningId);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Route network', $window->filter('h1')->text());
        $this->assertCount(1, $window->filter('#map-routenet'));
        $this->assertStringContainsString('Positions 8.', $window->filter('.panel-content .info')->text());
        $this->assertStringContainsString('Limit 500.', $window->filter('.panel-content .info')->text());
        $this->assertSame(['2', $running->getName(), '2025'], $window->filter('.panel-menu li.active')->each(static fn ($item): string => $item->text()));
        $menus = $window->filter('.panel-menu > ul > li.with-submenu');
        $this->assertCount(3, $menus);
        $this->assertCount(5, $menus->eq(0)->filter('.submenu a'));
        $this->assertGreaterThanOrEqual(3, $menus->eq(1)->filter('.submenu a')->count());
        $this->assertGreaterThanOrEqual(5, $menus->eq(2)->filter('.submenu a')->count());
        $allYears = $menus->eq(2)->selectLink('All years')->link()->getUri();
        parse_str((string) parse_url($allYears, PHP_URL_QUERY), $parameters);
        $this->assertSame([
            'posint' => '2',
            'sport' => (string) $runningId,
            'y' => '-1',
        ], $parameters);
        $html = (string) $this->Client->getResponse()->getContent();
        $map = json_decode((string) $window->filter('#map-routenet')->attr('data-runalyze-map'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([$activities[1]->getId(), $activities[0]->getId()], array_column($map['routes'], 'id'));
        $this->assertSame($activities[1]->getId(), $map['activeRoute']);
        $this->assertTrue($map['scroll']);
        $this->assertFalse($map['boundsBeforeRoutes']);
        $this->assertSame([16, 16], $map['boundsPadding']);
        $this->assertFalse($map['resizeIframe']);
        [[$south, $west], [$north, $east]] = $map['bounds'];
        $this->assertEqualsWithDelta(48.10, $south, 0.000001);
        $this->assertEqualsWithDelta(52.5018, $north, 0.000001);
        $this->assertEqualsWithDelta(11.50, $west, 0.000001);
        $this->assertEqualsWithDelta(13.3018, $east, 0.000001);
        foreach ($map['routes'] as $mapRoute) {
            $this->assertFalse($mapRoute['routeOptions']['autofit']);
            $this->assertSame('#FF5500', $mapRoute['routeOptions']['options']['color']);
            $this->assertStringContainsString('Hill &lt;trail&gt;', (string) $mapRoute['routeOptions']['tooltip']);
            $this->assertStringNotContainsString('<trail>', (string) $mapRoute['routeOptions']['tooltip']);
            $this->assertCount(1, $mapRoute['segments']);
            $segment = $mapRoute['segments'][0];
            $this->assertCount(4, $segment);
            for ($index = 1; $index < count($segment); ++$index) {
                $this->assertEqualsWithDelta(0.0006, $segment[$index][0] - $segment[$index - 1][0], 0.000001);
                $this->assertEqualsWithDelta(0.0006, $segment[$index][1] - $segment[$index - 1][1], 0.000001);
            }
        }

        $this->assertStringNotContainsString('RunalyzeLeaflet.Routes.addRoute(', $html);
        $this->assertStringNotContainsString('RunalyzeLeaflet.map().fitBounds(', $html);
        $this->assertGreaterThan($west, $east);
        $this->assertStringContainsString('Hill', $html);
        $this->assertStringNotContainsString('<trail>', $html);
        $this->assertStringNotContainsString('Private waypoint', $html);

        $direct = $this->Client->request('GET', $url . '?y=-1&posint=999');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $direct->filter('html #map-routenet'));
        $directMap = json_decode((string) $direct->filter('#map-routenet')->attr('data-runalyze-map'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([$activities[3]->getId(), $activities[1]->getId(), $activities[0]->getId(), $activities[2]->getId()], array_column($directMap['routes'], 'id'));
        $this->assertStringContainsString('Limit 1250.', $direct->filter('.panel-content .info')->text());
        $this->assertStringContainsString('Last year', (string) $this->Client->getResponse()->getContent());
        $this->assertStringContainsString('Bike course', (string) $this->Client->getResponse()->getContent());
        $empty = $this->Client->xmlHttpRequest('GET', $url . '?y=2000&posint=invalid');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $empty->filter('#map-routenet'));
        $this->assertSame('There are no routes matching the criterias.', $empty->filter('.panel-content .error')->text());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testWeatherShowsMonthlyStatisticsAndPersistsOwnedEquipmentSelections(): void
    {
        $entityManager = $this->getEntityManager();
        $other = $this->registerUniqueAccount();
        $account = $this->findExisting(Account::class, $this->idOf($this->Account));
        $plugin = $this->findPluginOf($account, 'RunalyzePluginStat_Wetter');
        $running = $this->findSportOf($account, InternalSport::Running);
        $cycling = $this->findSportOf($account, InternalSport::Cycling);
        $foreignRunning = $this->findSportOf($other, InternalSport::Running);
        $type = new EquipmentType()->setAccount($account)->setName('Winter & road');
        $foreignType = new EquipmentType()->setAccount($other)->setName('Private equipment');
        $shoes = new Equipment()->setAccount($account)->setType($type)->setName('Shoes <winter>');
        foreach ([$type, $foreignType, $shoes] as $entity) {
            $entityManager->persist($entity);
        }

        $activities = [];
        foreach ([
            [$account, $running, '2025-01-01 00:00:00', 0, 20, 45, WeatherCondition::Sunny->value, $shoes],
            [$account, $running, '2025-01-01 23:59:59', 10, 40, 80, WeatherCondition::Rainy->value, $shoes],
            [$account, $running, '2025-02-01 00:00:00', -5, null, null, WeatherCondition::Snowing->value, $shoes],
            [$account, $running, '2025-02-04 00:00:00', null, null, null, WeatherCondition::Sunny->value, $shoes],
            [$account, $cycling, '2025-01-01 00:00:00', 35, 60, 90, WeatherCondition::Rainy->value, null],
            [$account, $running, '2024-12-31 23:59:59', 25, null, null, WeatherCondition::Sunny->value, $shoes],
            [$other, $foreignRunning, '2025-01-01 00:00:00', 99, 90, 99, WeatherCondition::Sunny->value, null],
        ] as [$owner, $sport, $date, $temperature, $wind, $humidity, $condition, $equipment]) {
            $activity = new Training()->setAccount($owner)->setSport($sport)->setTime(strtotime($date . ' UTC'))
                ->setS(1800)->setTemperature($temperature)->setWindSpeed($wind)->setHumidity($humidity)->setWeatherid($condition);
            if ($equipment instanceof \Runalyze\Bundle\CoreBundle\Entity\Equipment) {
                $activity->addEquipment($equipment);
            }

            $entityManager->persist($activity);
            $activities[] = $activity;
        }

        $entityManager->flush();
        $typeId = (string) $type->getId();
        $entityManager->persist(new PluginConf()->setPlugin($plugin)->setConfig('equipment_type')->setValue($typeId));
        $entityManager->flush();

        $id = $this->idOf($plugin);
        $this->loginClient($this->Client, $account, 'default');
        $dashboard = $this->Client->request('GET', '/dashboard?pluginid=' . $id . '&jahr=2025&sport=' . $running->getId());
        $this->assertStatusCode(200, $this->Client);
        $monthly = $dashboard->filter('#statistics-inner .statistics-weather-monthly');
        $this->assertSame(['°C', "5\u{00a0}°C", "-5\u{00a0}°C"], $monthly->filter('tbody tr')->first()->filter('td')->slice(0, 3)->each(static fn ($cell): string => $cell->text()));
        $sunny = $monthly->filter('tbody tr')->reduce(static fn ($row): bool => $row->filter('i.weather-sun')->count() > 0);
        $this->assertSame(['1x', '1x'], $sunny->filter('td')->slice(1, 2)->each(static fn ($cell): string => $cell->text()));
        $equipment = $monthly->filter('tbody tr')->last()->filter('td')->slice(0, 3)->each(static fn ($cell): string => $cell->text());
        $this->assertSame(['Shoes <winter>', '2x', '2x'], $equipment);
        $this->assertSame(
            ['Shoes <winter>', "-5\u{00a0}°C to 10\u{00a0}°C", "2\u{00a0}°C"],
            $dashboard->filter('.statistics-weather-equipment tbody td')->slice(0, 3)->each(static fn ($cell): string => $cell->text())
        );
        $extremes = $dashboard->filter('.statistics-weather-extremes a.training');
        $this->assertSame((string) $activities[1]->getId(), $extremes->first()->attr('rel'));
        $this->assertSame('01.01.2025', $extremes->first()->text());
        $this->assertStringNotContainsString('99', $dashboard->filter('.statistics-weather-extremes')->text());
        $this->assertSame('/plugin/RunalyzePluginStat_Wetter/window.php', $dashboard->filter('a[aria-label="Show temperature plots"]')->attr('href'));
        $this->assertCount(1, $dashboard->filter('#statistics-inner .panel-menu > ul'));
        $this->assertCount(4, $dashboard->filter('#statistics-inner .panel-menu > ul > li'));

        $display = '/my/plugin/' . $id . '?jahr=2025';
        $settings = $entityManager->getRepository(PluginConf::class);
        $this->Client->xmlHttpRequest('GET', $display . '&dat=' . $foreignType->getId());
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame($typeId, $settings->findValuesForPlugins([$id])[$id]['equipment_type']);
        $this->assertStringNotContainsString('Private equipment', (string) $this->Client->getResponse()->getContent());
        $cleared = $this->Client->xmlHttpRequest('GET', $display . '&dat=0');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $cleared->filter('.statistics-weather-equipment'));
        $this->assertSame('0', $settings->findValuesForPlugins([$id])[$id]['equipment_type']);
        $this->postWithToken('/call/call.Plugin.config.php?id=' . $id, [
            'edit' => 'true',
            'equipment_type' => $typeId,
        ], true);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame($typeId, $settings->findValuesForPlugins([$id])[$id]['equipment_type']);
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testTemperatureWindowShowsAccountAveragesAndChangesYearAtTheOriginalUrl(): void
    {
        $entityManager = $this->getEntityManager();
        $other = $this->registerUniqueAccount();
        $account = $this->findExisting(Account::class, $this->idOf($this->Account));
        $running = $this->findSportOf($account, InternalSport::Running);
        $foreignRunning = $this->findSportOf($other, InternalSport::Running);
        $entityManager->persist(new Conf()->setAccount($account)->setCategory('general')->setKey('TEMPERATURE_UNIT')->setValue('°F'));
        foreach ([
            [$account, $running, '2025-01-01 08:00:00', 0],
            [$account, $running, '2025-01-01 23:59:59', 10],
            [$account, $running, '2025-01-02 00:00:00', 0],
            [$account, $running, '2024-12-31 23:59:59', 20],
            [$other, $foreignRunning, '2025-01-01 12:00:00', 95],
        ] as [$owner, $sport, $date, $temperature]) {
            $entityManager->persist(new Training()->setAccount($owner)->setSport($sport)->setTime(strtotime($date . ' UTC'))
                ->setS(1800)->setTemperature($temperature));
        }

        $entityManager->flush();

        $url = '/plugin/RunalyzePluginStat_Wetter/window.php';
        $this->Client->request('GET', $url);
        $this->assertStatusCode(302, $this->Client);
        $this->loginClient($this->Client, $account, 'default');
        $window = $this->Client->xmlHttpRequest('GET', $url . '?y=2025');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Temperatures', $window->filter('h1')->text());
        $this->assertCount(2, $window->filter('#average, #year2025'));
        $daily = $this->chartData($window, 'year2025');
        $this->assertSame([[1735689600000, 41.0], [1735776000000, 32.0]], $daily['Temperatures 2025']);
        $average = $this->chartData($window, 'average');
        $this->assertSame([0, 38.0], $average[2025][0]);
        $this->assertSame([1, null], $average[2025][1]);
        $this->assertSame([11, 68.0], $average[2024][11]);
        $specification = json_decode((string) $window->filter('#year2025')->attr('data-runalyze-chart'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('y', $specification['series'][0]['markings'][0]['axis']);
        $this->assertEqualsWithDelta(32.0, $specification['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
        $this->assertArrayNotHasKey('to', $specification['series'][0]['markings'][0]);
        $this->assertSame('y', $specification['series'][0]['markings'][1]['axis']);
        $this->assertEqualsWithDelta(32.0, $specification['series'][0]['markings'][1]['to'], PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(-146.2, $specification['series'][0]['markings'][1]['from'], 0.000001);

        $previous = $window->selectLink('2024')->link()->getUri();
        $this->assertStringEndsWith('?y=2024', $previous);
        $direct = $this->Client->request('GET', $previous);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $direct->filter('html #year2024'));
        $this->assertSame([[1735603200000, 68.0]], $this->chartData($direct, 'year2024')['Temperatures 2024']);
        $empty = $this->Client->xmlHttpRequest('GET', $url . '?y=2000');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $empty->filter('#year2000'));
        $this->assertStringContainsString('No data available.', (string) $this->Client->getResponse()->getContent());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testSummaryStatisticsUseCalendarMonthsAndYearsAndPreserveDatasetColumns(): void
    {
        $entityManager = $this->getEntityManager();
        $other = $this->registerUniqueAccount();
        $account = $this->findExisting(Account::class, $this->idOf($this->Account));
        $plugin = $this->findPluginOf($account, 'RunalyzePluginStat_Statistiken');
        $running = $this->findSportOf($account, InternalSport::Running);
        $cycling = $this->findSportOf($account, InternalSport::Cycling);
        $foreign = $this->findSportOf($other, InternalSport::Running);
        $entityManager->persist(new Dataset()->setAccount($account)->setKeyId(DatasetKey::Distance->value)->setStyle('font-weight:bold;'));
        $entityManager->persist(new Dataset()->setAccount($account)->setKeyId(DatasetKey::HeartrateAverage->value)->setPosition(1));
        $entityManager->persist(new Dataset()->setAccount($account)->setKeyId(DatasetKey::Pace->value)->setPosition(2));
        $entityManager->persist(new Dataset()->setAccount($account)->setKeyId(DatasetKey::Temperature->value)->setActive(false)->setPosition(3));

        foreach ([
            [$account, $running, '2024-12-31 23:59:59', 24.0, 3000, null],
            [$account, $running, '2025-01-01 00:00:00', 10.0, 1000, 101],
            [$account, $running, '2025-01-31 23:59:59', 20.0, 2000, 151],
            [$account, $running, '2025-02-01 00:00:00', 45.0, 4500, null],
            [$account, $cycling, '2025-01-01 00:00:00', 99.0, 9900, null],
            [$other, $foreign, '2025-01-01 12:00:00', 500.0, 10000, null],
        ] as [$owner, $sport, $date, $distance, $duration, $heartRate]) {
            $entityManager->persist(new Training()->setAccount($owner)->setSport($sport)->setTime(strtotime($date . ' UTC'))
                ->setS($duration)->setDistance($distance)->setPulseAvg($heartRate));
        }

        $entityManager->flush();
        $id = $this->idOf($plugin);
        $this->loginClient($this->Client, $account, 'default');
        $dashboard = $this->Client->request('GET', '/dashboard?pluginid=' . $id . '&jahr=2025');
        $this->assertStatusCode(200, $this->Client);
        $monthly = $dashboard->filter('#statistics-inner .summary-month');
        $this->assertCount(12, $monthly->filter('tbody tr'));
        $this->assertCount(0, $dashboard->filter('#statistics-inner .summary-week'));
        $january = $monthly->filter('tbody tr')->last();
        $this->assertSame('January', $january->filter('a')->text());
        $this->assertCount(1, $january->filter('a[data-runalyze-restart-pace]'));
        $this->assertNull($january->filter('a')->attr('onclick'));
        $this->assertSame('2x', $january->filter('td')->eq(1)->text());
        $this->assertStringContainsString('30,0', $january->filter('td[style="font-weight:bold;"]')->text());
        $this->assertSame("67\u{00a0}%", $january->filter('td')->eq(3)->text());
        $february = $monthly->filter('tbody tr')->eq(10);
        $this->assertStringContainsString('+50', $february->filter('td')->eq(2)->text());
        parse_str((string) parse_url($january->filter('a')->link()->getUri(), PHP_URL_QUERY), $parameters);
        $this->assertSame((string) strtotime('2025-01-01 UTC'), $parameters['start']);
        $this->assertSame((string) strtotime('2025-01-31 23:59:59 UTC'), $parameters['end']);
        $this->assertSame((string) $running->getId(), $parameters['sport']);

        $display = '/my/plugin/' . $id;
        $all = $this->Client->xmlHttpRequest('GET', $display . '?jahr=2025&sport=-1');
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('129,0', $all->filter('.summary-month tbody tr')->last()->text());
        $years = $this->Client->xmlHttpRequest('GET', $display . '?jahr=-1');
        $this->assertStatusCode(200, $this->Client);
        $yearRows = $years->filter('.summary-year tbody tr');
        $this->assertStringContainsString('24,0', $yearRows->last()->text());
        $this->assertStringContainsString('75,0', $yearRows->reduce(static fn ($row): bool => $row->filter('a')->text() === '2025')->text());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testSummaryStatisticsSupportTrainingWeeksStreaksAndSavedSettings(): void
    {
        $account = $this->Account->setTimezone(TimezoneIds::UTC);
        $entityManager = $this->getEntityManager();
        $plugin = $this->findPluginOf($account, 'RunalyzePluginStat_Statistiken');
        $running = $this->findSportOf($account, InternalSport::Running);
        $cycling = $this->findSportOf($account, InternalSport::Cycling);
        $entityManager->persist(new PluginConf()->setPlugin($plugin)->setConfig('show_streak_days')->setValue('3'));
        $entityManager->persist(new Conf()->setAccount($account)->setCategory('general')->setKey('WEEK_START')->setValue('0'));

        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        foreach ([
            [$running, $today->modify('-2 days')->getTimestamp()],
            [$running, $today->modify('-1 day')->getTimestamp()],
            [$running, $today->modify('-1 day +12 hours')->getTimestamp()],
            [$running, $today->modify('+1 day')->getTimestamp()],
            [$cycling, $today->getTimestamp()],
            [$running, strtotime('2024-12-29 00:00:00 UTC')],
            [$running, strtotime('2025-01-04 23:59:59 UTC')],
            [$running, strtotime('2025-01-05 00:00:00 UTC')],
        ] as [$sport, $time]) {
            $entityManager->persist(new Training()->setAccount($account)->setSport($sport)->setTime($time)->setS(1800)->setDistance(5.0));
        }

        $entityManager->flush();
        $id = $this->idOf($plugin);
        $this->loginClient($this->Client, $account, 'default');
        $url = '/my/plugin/' . $id;
        $overview = $this->Client->xmlHttpRequest('GET', $url);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(6, $overview->filter('.summary-month tbody tr'));
        $this->assertCount(10, $overview->filter('.summary-week tbody tr'));
        $this->assertSame('If you run today: 3 days of running since ' . $today->modify('-2 days')->format('d.m.Y'), $overview->filter('.summary-streak')->text());
        $weeks = $this->Client->xmlHttpRequest('GET', $url . '?jahr=2025&dat=allWeeks');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $weeks->filter('.summary-month, .summary-streak'));
        $this->assertSame('All training weeks 2025', $weeks->filter('.summary-week th')->text());
        $first = $weeks->filter('.summary-week tbody tr')->last();
        $this->assertSame('Week 1', $first->filter('a')->text());
        $this->assertSame('29.12 - 04.01', $first->filter('td')->first()->filter('span')->text());
        $this->assertSame('2x', $first->filter('td')->eq(1)->text());

        $config = '/call/call.Plugin.config.php?id=' . $id;
        $configuration = $this->Client->xmlHttpRequest('GET', $config);
        $this->assertSame('3', $configuration->filter('input[name=show_streak_days]')->attr('value'));
        $this->postWithToken($config, [
            'edit' => 'true',
            'show_streak_days' => '7',
        ], true);
        $this->assertStatusCode(200, $this->Client);
        $settings = $entityManager->getRepository(PluginConf::class)->findValuesForPlugins([$id])[$id];
        $this->assertSame('0', $settings['compare_weeks']);
        $this->assertSame('0', $settings['show_streak']);
        $this->assertSame('7', $settings['show_streak_days']);
        $overview = $this->Client->xmlHttpRequest('GET', $url);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $overview->filter('.summary-streak, .summary-table td small'));
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testSharedAthleteYearSummaryUsesTheOwnersDatasetAndSharingSettings(): void
    {
        $entityManager = $this->getEntityManager();
        $visitor = $this->registerUniqueAccount();
        $owner = $this->findExisting(Account::class, $this->idOf($this->Account));
        $running = $this->findSportOf($owner, InternalSport::Running);
        $cycling = $this->findSportOf($owner, InternalSport::Cycling);
        $visitorRunning = $this->findSportOf($visitor, InternalSport::Running);
        $sharing = new Conf()->setAccount($owner)->setCategory('privacy')->setKey('TRAINING_LIST_STATISTICS')->setValue('true');
        $entityManager->persist($sharing);
        $entityManager->persist(new Conf()->setAccount($owner)->setCategory('privacy')->setKey('TRAINING_LIST_PUBLIC')->setValue('true'));
        $entityManager->persist(new Conf()->setAccount($owner)->setCategory('privacy')->setKey('TRAINING_LIST_ALL')->setValue('true'));
        $entityManager->persist(new Conf()->setAccount($owner)->setCategory('general')->setKey('DISTANCE_UNIT_SYSTEM')->setValue('imperial'));
        $entityManager->persist(new Conf()->setAccount($owner)->setCategory('activity-view')->setKey('TRAINING_DECIMALS')->setValue('2'));
        $entityManager->persist(new Conf()->setAccount($visitor)->setCategory('general')->setKey('DISTANCE_UNIT_SYSTEM')->setValue('metric'));
        $entityManager->persist(new Dataset()->setAccount($owner)->setKeyId(DatasetKey::Distance->value)->setPrivacy(true));
        $entityManager->persist(new Dataset()->setAccount($owner)->setKeyId(DatasetKey::Duration->value)->setPrivacy(false)->setPosition(1));

        foreach ([
            [$owner, $running, 3.0, true],
            [$owner, $running, 7.0, false],
            [$owner, $cycling, 99.0, true],
            [$visitor, $visitorRunning, 50.0, true],
        ] as [$account, $sport, $distance, $public]) {
            $entityManager->persist(new Training()->setAccount($account)->setSport($sport)->setTime(strtotime('2025-01-01 08:00:00 UTC'))
                ->setS(1800)->setDistance($distance)->setIsPublic($public));
        }

        $entityManager->flush();
        $url = '/athlete/' . $owner->getUserIdentifier();
        $this->loginClient($this->Client, $visitor, 'default');
        $page = $this->Client->request('GET', $url . '?_shared_athlete_account_id=' . $visitor->getId() . '&user=' . $visitor->getUsername());
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringStartsWith($url . '?start=', (string) $page->filter('#publicList #refreshDataBrowser')->attr('href'));
        $this->assertCount(0, $page->filter('#publicList .panel-menu .fa-address-card'));
        $year = $page->filter('#statistics-years .summary-year tbody tr')->reduce(static fn ($row): bool => $row->filter('a')->text() === '2025');
        $this->assertSame('publicList', $year->filter('a')->attr('target'));
        $this->assertStringContainsString($url, (string) $year->filter('a')->attr('href'));
        $this->assertSame('2x', $year->filter('td')->eq(1)->text());
        $this->assertCount(4, $year->filter('td'));
        $this->assertSame("6.21\u{00a0}mi", $year->filter('td')->last()->text());

        $sharing = $this->findExisting(Conf::class, $this->idOf($sharing));
        $sharing->setValue('false');

        $entityManager->flush();
        $page = $this->Client->request('GET', $url);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $page->filter('#statistics-years'));
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testRaceStatisticsPreserveBestsTrendsSettingsAndOwnedFunRaceMarkers(): void
    {
        $entityManager = $this->getEntityManager();
        $other = $this->registerUniqueAccount();
        $account = $this->findExisting(Account::class, $this->idOf($this->Account));
        $account->setGender(Gender::Female)->setBirthyear(1985);
        $entityManager->persist(new Conf()->setAccount($account)->setCategory('general')->setKey('WEEK_START')->setValue('0'));
        $entityManager->persist(new Conf()->setAccount($other)->setCategory('general')->setKey('WEEK_START')->setValue('1'));
        $running = $this->findSportOf($account, InternalSport::Running);
        $cycling = $this->findSportOf($account, InternalSport::Cycling);
        $foreignRunning = $this->findSportOf($other, InternalSport::Running);
        $plugin = $this->findPluginOf($account, 'RunalyzePluginStat_Wettkampf');
        $id = $this->idOf($plugin);
        $activities = [];
        foreach ([
            [$account, $running, '2025-02-09', 10.0, 3200.0, 'Spring <race>'],
            [$account, $running, '2024-01-01', 10.0, 3500.0, 'Winter race'],
            [$account, $running, '2025-02-10', 7.0, 2400.0, 'Single distance'],
            [$account, $cycling, '2025-02-09', 10.0, 1600.0, 'Cycling race'],
            [$other, $foreignRunning, '2025-02-10', 10.0, 1950.0, 'Foreign race'],
        ] as [$owner, $sport, $date, $km, $seconds, $name]) {
            $activity = new Training()->setAccount($owner)->setSport($sport)->setTime(strtotime($date . ' UTC'))
                ->setS($seconds)->setDistance($km)->setWeatherid(WeatherCondition::Sunny->value)->setTemperature(12);
            $race = new Raceresult()->fillFromActivity($activity)->setName($name)->setPlaceTotal(3)->setParticipantsTotal(100);
            $entityManager->persist($activity);
            $entityManager->persist($race);
            $activities[] = $activity;
        }

        $entityManager->flush();
        $otherResult = $activities[4]->getId();
        $funId = $activities[0]->getId();
        $winterId = $activities[1]->getId();
        $configuration = $entityManager->getRepository(PluginConf::class);
        $entityManager->persist(new PluginConf()->setPlugin($plugin)->setConfig('fun_ids')->setValue((string) $winterId));
        $entityManager->flush();

        $this->loginClient($this->Client, $account, 'default');
        $url = '/my/plugin/' . $id;
        $dashboard = $this->Client->request('GET', '/dashboard?pluginid=' . $id);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Spring <race>', $dashboard->filter('#pb-table a.training')->text());
        $this->assertSame(
            'call/call.DataBrowser.display.php?start=' . strtotime('2025-02-09 UTC') . '&end=' . strtotime('2025-02-15 23:59:59 UTC'),
            $dashboard->filter('#pb-table a[rel="week-link"]')->attr('href')
        );
        $this->assertSame('09.02.2025', $dashboard->filter('#pb-table a[rel="week-link"]')->text());
        $this->assertCount(1, $dashboard->filter('#pb-table td.small i.weather-sun'));
        $this->assertSame("sunny at 12\u{A0}°C", $dashboard->filter('#pb-table tbody tr')->first()->filter('td')->slice(-5, 1)->text());
        $placements = $dashboard->filter('#pb-table tbody tr')->first()->filter('td')->slice(-4, 3);
        $this->assertSame(['3.', '-', '-'], $placements->each(static fn ($cell): string => $cell->text()));
        $this->assertSame('of 100 overall (first 3%)', $placements->filter('span[rel="tooltip"]')->attr('title'));

        $foreignPlugin = $this->findPluginOf($other, 'RunalyzePluginStat_Wettkampf');
        $presenter = self::getContainer()->get(RaceStatisticsPresenter::class);
        $foreignData = $presenter->present($other, $foreignPlugin, new InputBag());
        $this->assertSame([$otherResult], array_keys($foreignData['races']));
        $this->assertSame(
            'call/call.DataBrowser.display.php?start=' . strtotime('2025-02-10 UTC') . '&end=' . strtotime('2025-02-16 23:59:59 UTC'),
            $foreignData['races'][$otherResult]['weekLink']['href']
        );
        $this->assertCount(3, $dashboard->filter('#all-competitions-table a.training'));
        $this->assertSame(
            ['false', 'false', 'false', 'false', 'false', 'germandate', 'distance', 'resulttime', 'temperature', 'false'],
            $dashboard->filter('#all-competitions-table th[data-sorter]')->extract(['data-sorter'])
        );
        $this->assertStringContainsString('Age grade', $dashboard->filter('#pb-table thead')->text());
        $grade = new Lookup(new FemaleTable(), 40)->getAgeGrade(10.0, 3200);
        $this->assertSame(number_format(100 * $grade->getPerformance(), 2) . ' %', $dashboard->filter('#pb-table tbody td[rel="tooltip"]')->text());
        $this->assertStringContainsString('3.', $dashboard->filter('#pb-table tbody')->text());
        $this->assertSame('53:20', $dashboard->filter('#race-year-comparison td strong')->text());
        $this->assertSame('2x', $dashboard->filter('#race-year-comparison tr.no-zebra td')->last()->text());
        $this->assertStringContainsString('4x', $dashboard->filter('#all-competitions')->text());
        $points = $this->chartData($this->Client->getCrawler(), 'bestzeit10000');
        $this->assertSame([[strtotime('2025-02-09 UTC') * 1000, 3200000.0]], array_first($points));

        $fragment = $this->Client->xmlHttpRequest('GET', $url . '?sport=' . $cycling->getId());
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Cycling race', $fragment->filter('#all-competitions-table a.training')->text());
        $this->assertStringContainsString("22,5\u{00a0}km/h", $fragment->filter('#all-competitions-table tbody')->text());
        $this->assertStringNotContainsString('Age grade', $fragment->filter('#pb-table thead')->text());

        foreach (['fun-' . $otherResult, 'fun-abc', 'fun-' . $funId . '-extra'] as $invalid) {
            $this->postWithToken($url . '?dat=' . $invalid, xhr: true);
            $this->assertStatusCode(200, $this->Client);
        }

        $this->Client->xmlHttpRequest('GET', $url . '?dat=fun-' . $funId);
        $this->assertStatusCode(200, $this->Client);
        $this->Client->xmlHttpRequest('POST', $url . '?dat=fun-' . $funId);
        $this->assertStatusCode(403, $this->Client);

        $this->assertSame((string) $winterId, $configuration->findValuesForPlugins([$id])[$id]['fun_ids']);

        for ($attempt = 0; $attempt < 2; ++$attempt) {
            $fragment = $this->postWithToken($url . '?dat=fun-' . $funId, xhr: true);
            $this->assertStatusCode(200, $this->Client);
            $this->assertCount(2, $fragment->filter('#pb-table button[data-runalyze-post-url*="dat=nofun-"], #all-competitions-table button[data-runalyze-post-url*="dat=nofun-' . $funId . '"]'));
        }

        $this->assertSame($winterId . ', ' . $funId, $configuration->findValuesForPlugins([$id])[$id]['fun_ids']);
        $points = $this->chartData($this->Client->getCrawler(), 'bestzeit10000');
        $this->assertSame([], array_first($points));

        $this->postWithToken($url . '?dat=nofun-' . $winterId, xhr: true);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame((string) $funId, $configuration->findValuesForPlugins([$id])[$id]['fun_ids']);

        $this->postWithToken('/call/call.Plugin.config.php?id=' . $id, [
            'edit' => 'true',
            'main_distance' => '7',
            'pb_distances' => '7, 10',
        ], true);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('7, 10', $configuration->findValuesForPlugins([$id])[$id]['pb_distances']);

        $fragment = $this->Client->xmlHttpRequest('GET', $url);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(2, $fragment->filter('#pb-table a.training'));
        $this->assertCount(1, $fragment->filter('[data-runalyze-chart-panel="bestzeit7000"]:not([hidden]) #bestzeit7000'));
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testSharedRaceComparisonUsesTheOwnerAndRequiresTheRacePlugin(): void
    {
        $entityManager = $this->getEntityManager();
        $visitor = $this->registerUniqueAccount();
        $owner = $this->findExisting(Account::class, $this->idOf($this->Account));
        $ownerSport = $this->findSportOf($owner, InternalSport::Running);
        $visitorSport = $this->findSportOf($visitor, InternalSport::Running);
        $plugin = $this->findPluginOf($owner, 'RunalyzePluginStat_Wettkampf');
        $entityManager->persist(new PluginConf()->setPlugin($plugin)->setConfig('pb_distances')->setValue('10'));
        foreach (['TRAINING_LIST_PUBLIC', 'TRAINING_LIST_STATISTICS'] as $key) {
            $entityManager->persist(new Conf()->setAccount($owner)->setCategory('privacy')->setKey($key)->setValue('true'));
        }

        foreach ([[$owner, $ownerSport, 3300.0], [$visitor, $visitorSport, 1800.0]] as [$account, $sport, $seconds]) {
            $activity = new Training()->setAccount($account)->setSport($sport)->setTime(strtotime('2025-01-01 UTC'))
                ->setS($seconds)->setDistance(10.0)->setIsPublic(true);
            $entityManager->persist($activity);
            $entityManager->persist(new Raceresult()->fillFromActivity($activity)->setName('Private race name'));
        }

        $entityManager->flush();
        $url = '/athlete/' . $owner->getUserIdentifier();
        $this->loginClient($this->Client, $visitor, 'default');
        $page = $this->Client->request('GET', $url . '?sport=' . $visitorSport->getId());
        $this->assertStatusCode(200, $this->Client);
        $comparison = $page->filter('#statistics-years #race-year-comparison');
        $this->assertSame('55:00', $comparison->filter('strong')->text());
        $this->assertSame('1x', $comparison->filter('tr.no-zebra td')->last()->text());
        $this->assertStringNotContainsString('Private race name', $comparison->text());

        $entityManager->remove($this->findExisting(Plugin::class, $this->idOf($plugin)));
        $entityManager->flush();

        $page = $this->Client->request('GET', $url);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $page->filter('#race-year-comparison'));
        $this->assertStringContainsString('No data available.', $page->filter('#statistics-years')->text());
    }

    /**
     * @return array<int|string, list<array{int, int|float|null}>>
     */
    private function chartData(Crawler $crawler, string $plot): array
    {
        $chart = $crawler->filter('#' . $plot . '[data-runalyze-chart]');
        $this->assertCount(1, $chart);
        $specification = json_decode((string) $chart->attr('data-runalyze-chart'), true, flags: JSON_THROW_ON_ERROR);

        return array_column($specification['series'], 'data', 'name');
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testPluginInstallActionPersistsPluginForAuthenticatedAccount(): void
    {
        $pluginKey = 'RunalyzePluginPanel_TagsSummary';

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->postWithToken('/call/call.Plugin.install.php?key=' . $pluginKey);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(
            'The plugin has been successfully installed.',
            (string) $this->Client->getResponse()->getContent()
        );

        $plugin = $this->getEntityManager()
            ->getRepository(Plugin::class)
            ->findOneBy([
                'account' => $this->Account,
                'key' => $pluginKey,
            ]);

        $this->assertInstanceOf(Plugin::class, $plugin);
        $this->assertSame(Plugin::TYPE_PANEL, $plugin->getType());
        $this->assertSame(Plugin::STATE_ACTIVE, $plugin->getActive());
        $this->assertSame(99, $plugin->getOrder());

        /** @var PluginInstallationManager $installationManager */
        $installationManager = self::getContainer()->get(PluginInstallationManager::class);

        $this->assertTrue($installationManager->isInstalled($pluginKey));

        $this->request('GET', '/call/call.Plugin.config.php?id=' . $plugin->getId());

        $this->assertStatusCode(200, $this->Client);

        $this->postWithToken('/call/call.Plugin.install.php?key=' . $pluginKey);

        $this->assertStatusCode(404, $this->Client);
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testSportsPanelCanBeInstalledAndConfiguredWithoutLegacyClass(): void
    {
        $repository = $this->getEntityManager()->getRepository(Plugin::class);
        $existing = $repository->findOneBy([
            'account' => $this->Account,
            'key' => 'RunalyzePluginPanel_Sports',
        ]);

        if ($existing instanceof Plugin) {
            $this->getEntityManager()->remove($existing);
            $this->getEntityManager()->flush();
        }

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->postWithToken('/call/call.Plugin.install.php?key=RunalyzePluginPanel_Sports');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(
            'The plugin has been successfully installed.',
            (string) $this->Client->getResponse()->getContent()
        );

        $plugin = $this->getEntityManager()
            ->getRepository(Plugin::class)
            ->findOneBy([
                'account' => $this->Account,
                'key' => 'RunalyzePluginPanel_Sports',
            ]);

        $this->assertInstanceOf(Plugin::class, $plugin);
        $this->assertSame(Plugin::TYPE_PANEL, $plugin->getType());

        $this->request('GET', '/call/call.Plugin.config.php?id=' . $plugin->getId());

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(
            'This plugin has no configurable options.',
            (string) $this->Client->getResponse()->getContent()
        );

        $this->request('GET', '/my/plugin/' . $plugin->getId());

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="sports_0"', (string) $this->Client->getResponse()->getContent());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testPluginInstallationConfigurationAndDisplayDoNotInitializeLegacyFrontend(): void
    {
        $entityManager = $this->getEntityManager();
        $existing = $entityManager->getRepository(Plugin::class)->findOneBy([
            'account' => $this->Account,
            'key' => 'RunalyzePluginPanel_Sports',
        ]);

        if ($existing instanceof Plugin) {
            $entityManager->remove($existing);
            $entityManager->flush();
        }

        $otherAccount = $this->registerUniqueAccount();
        $account = $this->findExisting(Account::class, $this->idOf($this->Account));
        $running = $this->findSportOf($account, InternalSport::Running);
        $otherRunning = $this->findSportOf($otherAccount, InternalSport::Running);

        $activity = new Training()
            ->setAccount($account)
            ->setSport($running)
            ->setTime(strtotime('2025-01-08 02:00:00 UTC'))
            ->setS(3600)
            ->setDistance(12.34)
            ->setWeatherid(WeatherCondition::Sunny->value);
        $foreignActivity = new Training()
            ->setAccount($otherAccount)
            ->setSport($otherRunning)
            ->setTime(strtotime('2025-01-08 03:15:00 UTC'))
            ->setS(3600)
            ->setDistance(98.76);
        $entityManager->persist($activity);
        $entityManager->persist($foreignActivity);
        $entityManager->persist(new Raceresult()->fillFromActivity($activity)->setOfficialDistance(10.0)->setName('Cold <race>'));
        $entityManager->persist(new Raceresult()->fillFromActivity($foreignActivity)->setOfficialDistance(10.0)->setName('Foreign race'));
        $entityManager->persist(new Conf()->setAccount($account)->setCategory('general')->setKey('WEEK_START')->setValue('0'));
        $entityManager->persist(new Conf()->setAccount($account)->setCategory('activity-view')->setKey('TRAINING_DECIMALS')->setValue('2'));
        $entityManager->persist(new Conf()->setAccount($account)->setCategory('vo2max')->setKey('VO2MAX_USE_CORRECTION_FOR_ELEVATION')->setValue('true'));
        $entityManager->persist(new Conf()->setAccount($account)->setCategory('vo2max')->setKey('VO2MAX_MANUAL_CORRECTOR')->setValue('1'));
        $entityManager->persist(new Dataset()->setAccount($account)->setKeyId(DatasetKey::Distance->value));
        $entityManager->persist(new Dataset()->setAccount($account)->setKeyId(DatasetKey::VO2maxValue->value)->setPosition(1));
        $entityManager->persist(new Conf()->setAccount($account)->setCategory('data')->setKey('VO2MAX_FORM')->setValue('48.25'));
        $entityManager->persist(new Conf()->setAccount($otherAccount)->setCategory('data')->setKey('BASIC_ENDURANCE')->setValue('83'));
        $entityManager->flush();

        $activity->setVO2max(40.0)->setVO2maxWithElevation(50.0)->setUseVO2max(true);
        $entityManager->flush();

        $foreignPlugin = $entityManager->getRepository(Plugin::class)->findOneBy([
            'account' => $otherAccount,
            'key' => 'RunalyzePluginStat_Trainingszeiten',
        ]);
        $this->assertInstanceOf(Plugin::class, $foreignPlugin);

        $script = <<<'PHP_WRAP'
        use App\Kernel;
        use PHPUnit\Framework\Assert;
        use Runalyze\Bundle\CoreBundle\Entity\Account;
        use Runalyze\Bundle\CoreBundle\Entity\Conf;
        use Runalyze\Bundle\CoreBundle\Entity\Plugin;
        use Runalyze\Bundle\CoreBundle\Entity\PluginConf;
        use Symfony\Component\Dotenv\Dotenv;

        require 'vendor/autoload.php';
        new Dotenv()->bootEnv('.env');

        $assertCold = static function (): void {
            Assert::assertFalse(defined('RUNALYZE'));
            Assert::assertFalse(defined('FRONTEND_PATH'));
            Assert::assertFalse(defined('PREFIX'));
            Assert::assertFalse(defined('DAY_IN_S'));
        };

        $assertCold();
        $kernel = new Kernel('test', true);
        $kernel->boot();

        try {
            $container = $kernel->getContainer()->get('test.service_container');
            $doctrine = $container->get('doctrine');
            $account = $doctrine->getRepository(Account::class)->find((int) $argv[1]);
            Assert::assertInstanceOf(Account::class, $account);
            $client = $container->get('test.client');
            $client->disableReboot();
            $client->catchExceptions(false);
            $client->loginUser($account, 'default');
            $assertCold();

            $token = [
                '_token' => $client->request('GET', '/settings/account')->filter('meta[name="runalyze-panel-write-token"]')->attr('content'),
            ];
            $assertCold();

            $page = $client->request('POST', '/call/call.Plugin.install.php?key=RunalyzePluginPanel_Sports', $token);
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertStringContainsString('The plugin has been successfully installed.', $page->filter('p.okay')->text());
            Assert::assertCount(1, $page->filter('template[data-runalyze-command="reload-content"]'));
            Assert::assertCount(1, $page->filter('a[href="settings?key=config_tab_plugins&external=true"]'));
            $assertCold();

            $plugin = $doctrine->getRepository(Plugin::class)->findOneBy([
                'account' => $account,
                'key' => 'RunalyzePluginPanel_Sports',
            ]);
            Assert::assertInstanceOf(Plugin::class, $plugin);
            Assert::assertSame(Plugin::TYPE_PANEL, $plugin->getType());
            Assert::assertSame(Plugin::STATE_ACTIVE, $plugin->getActive());

            $page = $client->xmlHttpRequest('GET', '/call/call.Plugin.config.php?id=' . $plugin->getId());
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertSame('This plugin has no configurable options.', $page->filter('p.info')->text());
            $assertCold();

            $page = $client->request('GET', '/my/plugin/' . $plugin->getId());
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertCount(1, $page->filter('#sports_0'));
            Assert::assertStringContainsString('12.34', $page->filter('#sports_3')->text());
            Assert::assertStringNotContainsString('98.76', $page->filter('#sports_3')->text());
            $assertCold();

            $page = $client->request('POST', '/call/call.Plugin.install.php?key=RunalyzePluginPanel_TagsSummary', $token);
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertStringContainsString('The plugin has been successfully installed.', $page->filter('p.okay')->text());
            $assertCold();

            $plugin = $doctrine->getRepository(Plugin::class)->findOneBy([
                'account' => $account,
                'key' => 'RunalyzePluginPanel_TagsSummary',
            ]);
            Assert::assertInstanceOf(Plugin::class, $plugin);
            $id = $plugin->getId();
            $url = '/call/call.Plugin.config.php?id=' . $id;

            $page = $client->xmlHttpRequest('GET', $url);
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertCount(1, $page->filter('select[name="tagssummary_timescale"]'));
            $assertCold();

            $page = $client->xmlHttpRequest('POST', $url, [
                ...$token,
                'edit' => 'true',
                'tagssummary_timescale' => '6',
            ]);
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertSame('6', $page->filter('select[name="tagssummary_timescale"] option[selected]')->attr('value'));
            Assert::assertCount(1, $page->filter('template[data-runalyze-command="reload-plugins"][data-runalyze-plugin-id="' . $id . '"]'));
            $configuration = $doctrine->getRepository(PluginConf::class)->findForPluginAndKey($id, 'tagssummary_timescale');
            Assert::assertInstanceOf(PluginConf::class, $configuration);
            Assert::assertSame('6', $configuration->getValue());
            $assertCold();

            $page = $client->xmlHttpRequest('POST', $url . '&active=0', $token);
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertStringContainsString('Activate plugin', $page->filter('.panel-content')->text());
            $assertCold();

            $page = $client->xmlHttpRequest('POST', $url . '&active=1', $token);
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertStringContainsString('Deactivate plugin', $page->filter('.panel-content')->text());
            $assertCold();

            $page = $client->xmlHttpRequest('GET', '/my/plugin/' . $id);
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertCount(1, $page->filter('#tags-summary'));
            $assertCold();

            $page = $client->request('POST', '/call/call.Plugin.install.php?key=RunalyzePluginStat_MonthlyStats', $token);
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertStringContainsString('The plugin has been successfully installed.', $page->filter('p.okay')->text());
            $assertCold();

            $plugin = $doctrine->getRepository(Plugin::class)->findOneBy([
                'account' => $account,
                'key' => 'RunalyzePluginStat_MonthlyStats',
            ]);
            Assert::assertInstanceOf(Plugin::class, $plugin);
            Assert::assertSame(Plugin::TYPE_STAT, $plugin->getType());
            $url = '/call/call.Plugin.config.php?id=' . $plugin->getId();

            $page = $client->xmlHttpRequest('GET', $url);
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertSame('There are no settings.', $page->filter('p.info')->text());
            $assertCold();

            $page = $client->xmlHttpRequest('POST', $url . '&active=0', $token);
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertStringContainsString('Activate plugin', $page->filter('.panel-content')->text());
            Assert::assertCount(1, $page->filter('template[data-runalyze-command="reload-content"]'));
            $assertCold();

            $page = $client->xmlHttpRequest('POST', $url . '&active=2', $token);
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertStringContainsString('Deactivate plugin', $page->filter('.panel-content')->text());
            $assertCold();

            $page = $client->xmlHttpRequest('GET', '/my/plugin/' . $plugin->getId() . '?sport=all&dat=km');
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertCount(1, $page->filter('.monthly-statistics-table'));
            Assert::assertStringContainsString('12.34', $page->filter('.monthly-statistics-table tbody')->text());
            Assert::assertStringNotContainsString('98.76', $page->filter('.monthly-statistics-table tbody')->text());
            $assertCold();

            $plugin = $doctrine->getRepository(Plugin::class)->findOneBy([
                'account' => $account,
                'key' => 'RunalyzePluginStat_Trainingszeiten',
            ]);
            Assert::assertInstanceOf(Plugin::class, $plugin);
            $id = (int) $plugin->getId();
            $url = '/call/call.Plugin.config.php?id=' . $id;

            $page = $client->xmlHttpRequest('GET', $url);
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertCount(1, $page->filter('input[name="show_extreme_times"][checked]'));
            $assertCold();

            $page = $client->xmlHttpRequest('POST', $url, [
                ...$token,
                'edit' => 'true',
            ]);
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertCount(0, $page->filter('input[name="show_extreme_times"][checked]'));
            Assert::assertCount(1, $page->filter('template[data-runalyze-command="reload-plugins"][data-runalyze-plugin-id="' . $id . '"]'));
            $configuration = $doctrine->getRepository(PluginConf::class)->findForPluginAndKey($id, 'show_extreme_times');
            Assert::assertInstanceOf(PluginConf::class, $configuration);
            Assert::assertSame('0', $configuration->getValue());
            $assertCold();

            $page = $client->xmlHttpRequest('POST', $url, [
                ...$token,
                'edit' => 'true',
                'show_extreme_times' => '1',
            ]);
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertCount(1, $page->filter('input[name="show_extreme_times"][checked]'));
            Assert::assertSame('1', $doctrine->getRepository(PluginConf::class)->findValuesForPlugins([$id])[$id]['show_extreme_times']);
            $assertCold();

            $page = $client->xmlHttpRequest('GET', '/my/plugin/' . $id . '?jahr=2025');
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertCount(2, $page->filter('#daytime[data-runalyze-chart], #weekday[data-runalyze-chart]'));
            Assert::assertSame('02:00', $page->filter('.statistics-container tbody td.b')->text());
            $assertCold();

            $plugin = $doctrine->getRepository(Plugin::class)->findForAccountAndKey($account, 'RunalyzePluginStat_Statistiken');
            Assert::assertInstanceOf(Plugin::class, $plugin);
            $page = $client->xmlHttpRequest('GET', '/my/plugin/' . $plugin->getId() . '?jahr=2025');
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            $january = $page->filter('.summary-month tbody tr')->last();
            Assert::assertSame('January', $january->filter('a')->text());
            Assert::assertSame('1x', $january->filter('td')->eq(1)->text());
            Assert::assertStringContainsString('12,34', $january->filter('td')->eq(2)->text());
            Assert::assertSame('50.00', $january->filter('td')->eq(3)->text());
            $assertCold();

            $plugin = $doctrine->getRepository(Plugin::class)->findForAccountAndKey($account, 'RunalyzePluginStat_Wettkampf');
            Assert::assertInstanceOf(Plugin::class, $plugin);
            $page = $client->xmlHttpRequest('GET', '/my/plugin/' . $plugin->getId());
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertSame('Cold <race>', $page->filter('#all-competitions-table a.training')->text());
            Assert::assertStringNotContainsString('Foreign race', $page->filter('#all-competitions-table')->text());
            Assert::assertSame(
                'call/call.DataBrowser.display.php?start=' . strtotime('2025-01-05 UTC') . '&end=' . strtotime('2025-01-11 23:59:59 UTC'),
                $page->filter('#all-competitions-table a[rel="week-link"]')->attr('href')
            );
            $assertCold();

            $plugin = $doctrine->getRepository(Plugin::class)->findForAccountAndKey($account, 'RunalyzePluginPanel_Rechenspiele');
            Assert::assertInstanceOf(Plugin::class, $plugin);
            $configuration = $doctrine->getRepository(Conf::class);
            Assert::assertNull($configuration->findForAccountAndKey($account, 'BASIC_ENDURANCE'));

            $page = $client->xmlHttpRequest('GET', '/my/plugin/' . $plugin->getId());
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            $rows = $page->filter('#rechenspiele-values tr');
            Assert::assertSame('Effective VO2max', $rows->eq(0)->filter('strong')->text());
            Assert::assertSame('48.25', $rows->eq(0)->filter('td')->last()->text());
            Assert::assertSame('Marathon shape', $rows->eq(1)->filter('strong')->text());
            $shape = $configuration->findForAccountAndKey($account, 'BASIC_ENDURANCE');
            Assert::assertInstanceOf(Conf::class, $shape);
            Assert::assertSame($shape->getValue() . ' %', $rows->eq(1)->filter('td')->last()->text());
            $foreignAccount = $doctrine->getRepository(Account::class)->find((int) $argv[3]);
            Assert::assertInstanceOf(Account::class, $foreignAccount);
            $foreignShape = $configuration->findForAccountAndKey($foreignAccount, 'BASIC_ENDURANCE');
            Assert::assertInstanceOf(Conf::class, $foreignShape);
            Assert::assertSame('83', $foreignShape->getValue());
            $assertCold();

            $page = $client->xmlHttpRequest('GET', '/my/plugin/' . $argv[2]);
            Assert::assertSame(200, $client->getResponse()->getStatusCode());
            Assert::assertStringContainsString('The plugin could not be found.', $page->text());
            Assert::assertCount(0, $page->filter('#daytime, #weekday'));
            $assertCold();

            $plugins = $doctrine->getRepository(Plugin::class);
            $page = $client->xmlHttpRequest('GET', '/_internal/plugin/all-panels');
            Assert::assertSame(200, $client->getResponse()->getStatusCode());

            foreach (['Sports', 'Rechenspiele', 'Prognose', 'Equipment', 'Sportler', 'TagsSummary'] as $name) {
                $panel = $plugins->findForAccountAndKey($account, 'RunalyzePluginPanel_' . $name);
                Assert::assertInstanceOf(Plugin::class, $panel);
                Assert::assertCount(1, $page->filter('#panel-' . $panel->getId() . ' .panel-heading h1'));
                $content = $page->filter('#panel-' . $panel->getId() . ' > .panel-content');
                Assert::assertCount(1, $content);
                if (in_array($name, ['Prognose', 'Equipment'], true)) {
                    Assert::assertSame('display:none;', $content->attr('style'));
                } else {
                    Assert::assertNull($content->attr('style'));
                }
            }

            $inactive = $plugins->findForAccountAndKey($account, 'RunalyzePluginPanel_Ziele');
            Assert::assertInstanceOf(Plugin::class, $inactive);
            Assert::assertCount(0, $page->filter('#panel-' . $inactive->getId()));

            $foreignPanel = $plugins->findForAccountAndKey($foreignAccount, 'RunalyzePluginPanel_Sports');
            Assert::assertInstanceOf(Plugin::class, $foreignPanel);
            Assert::assertCount(0, $page->filter('#panel-' . $foreignPanel->getId()));
            Assert::assertStringContainsString('12.34', $page->filter('#sports_3')->text());
            Assert::assertStringNotContainsString('98.76', $page->filter('#sports_3')->text());
            Assert::assertCount(1, $page->filter('#rechenspiele-values'));
            $assertCold();
        } finally {
            $kernel->shutdown();
        }

        echo 'Plugin installation, configuration and display without legacy bootstrap passed.';
        PHP_WRAP;

        $process = new Process([
            PHP_BINARY,
            '-d',
            'display_errors=stderr',
            '-r',
            $script,
            (string) $this->Account->getId(),
            (string) $foreignPlugin->getId(),
            (string) $otherAccount->getId(),
        ], dirname(__DIR__, 3), [
            'APP_ENV' => 'test',
            'APP_DEBUG' => '1',
            'TEST_SQLITE_PATH' => (string) $entityManager->getConnection()->getParams()['path'],
            'XDEBUG_MODE' => 'off',
        ]);
        $process->mustRun();
        $this->assertSame('Plugin installation, configuration and display without legacy bootstrap passed.', $process->getOutput());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testInstallationManagerRefreshesInstalledPluginDataAfterDatabaseChanges(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->request('GET', '/dashboard');

        $this->assertStatusCode(200, $this->Client);

        /** @var PluginInstallationManager $installationManager */
        $installationManager = self::getContainer()->get(PluginInstallationManager::class);

        $this->assertFalse($installationManager->isInstalled('plugin-added-after-first-read'));

        $plugin = new Plugin()
            ->setAccount($this->Account)
            ->setKey('plugin-added-after-first-read')
            ->setType(Plugin::TYPE_PANEL)
            ->setActive(Plugin::STATE_ACTIVE)
            ->setOrder(99);

        $this->getEntityManager()->persist($plugin);
        $this->getEntityManager()->flush();

        $this->assertTrue($installationManager->isInstalled('plugin-added-after-first-read'));
    }

    public function testPluginInstallActionRejectsAMissingKey(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->postWithToken('/call/call.Plugin.install.php');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testPluginConfigActionRequiresAuthentication(): void
    {
        $this->request('GET', '/call/call.Plugin.config.php');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function displayedPlugins(): iterable
    {
        yield 'panel' => ['RunalyzePluginPanel_Rechenspiele', '.panel-content'];
        yield 'statistic' => ['RunalyzePluginStat_Trainingszeiten', '.statistics-container'];
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    #[\PHPUnit\Framework\Attributes\DataProvider('displayedPlugins')]
    public function testPluginDisplayRendersOnePageForDirectRequestsAndOnlyTheContentForAjaxRequests(string $key, string $contentSelector): void
    {
        $plugin = $this->getEntityManager()->getRepository(Plugin::class)->findForAccountAndKey($this->Account, $key);
        $this->assertInstanceOf(Plugin::class, $plugin);
        $this->loginClient($this->Client, $this->Account, 'default');

        $page = $this->Client->request('GET', '/my/plugin/' . $plugin->getId());
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame(1, substr_count((string) $this->Client->getResponse()->getContent(), '<!DOCTYPE html>'));
        $this->assertCount(1, $page->filter('#headline'));
        $this->assertCount(1, $page->filter($contentSelector));

        $fragment = $this->Client->xmlHttpRequest('GET', '/my/plugin/' . $plugin->getId());
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString('<!DOCTYPE html>', (string) $this->Client->getResponse()->getContent());
        $this->assertCount(0, $fragment->filter('#headline'));
        $this->assertCount(1, $fragment->filter($contentSelector));
    }

    public function testPluginConfigActionShowsErrorMessageWhenIdIsMissing(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->request('GET', '/call/call.Plugin.config.php');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Something went wrong', (string) $this->Client->getResponse()->getContent());
    }

    public function testPluginConfigActionShowsErrorMessageWhenIdIsNotNumeric(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->request('GET', '/call/call.Plugin.config.php?id=not-a-number');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Something went wrong', (string) $this->Client->getResponse()->getContent());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testPluginConfigActionUpdatesActivationThroughTheInstallationManager(): void
    {
        $plugin = new Plugin()
            ->setAccount($this->Account)
            ->setKey('RunalyzePluginPanel_TagsSummary')
            ->setType(Plugin::TYPE_PANEL)
            ->setActive(Plugin::STATE_ACTIVE)
            ->setOrder(1);
        $this->getEntityManager()->persist($plugin);
        $this->getEntityManager()->flush();

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->postWithToken('/call/call.Plugin.config.php?id=' . $plugin->getId() . '&active=0');

        $this->assertStatusCode(200, $this->Client);
        $plugin = $this->getEntityManager()->getRepository(Plugin::class)->find($plugin->getId());
        $this->assertInstanceOf(Plugin::class, $plugin);
        $this->assertSame(Plugin::STATE_INACTIVE, $plugin->getActive());
        $this->assertStringContainsString('<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="' . $plugin->getId() . '"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('<template data-runalyze-command="reload-content"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('Runalyze.reload', (string) $this->Client->getResponse()->getContent());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testPluginConfigActionRejectsAnInvalidActivationState(): void
    {
        $plugin = new Plugin()
            ->setAccount($this->Account)
            ->setKey('RunalyzePluginPanel_TagsSummary')
            ->setType(Plugin::TYPE_PANEL)
            ->setActive(Plugin::STATE_ACTIVE)
            ->setOrder(1);
        $this->getEntityManager()->persist($plugin);
        $this->getEntityManager()->flush();

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->postWithToken('/call/call.Plugin.config.php?id=' . $plugin->getId() . '&active=99');

        $this->assertStatusCode(400, $this->Client);
        $plugin = $this->getEntityManager()->getRepository(Plugin::class)->find($plugin->getId());
        $this->assertInstanceOf(Plugin::class, $plugin);
        $this->assertSame(Plugin::STATE_ACTIVE, $plugin->getActive());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testPluginConfigActionPersistsSubmittedPanelSettings(): void
    {
        $plugin = new Plugin()
            ->setAccount($this->Account)
            ->setKey('RunalyzePluginPanel_TagsSummary')
            ->setType(Plugin::TYPE_PANEL)
            ->setActive(Plugin::STATE_ACTIVE)
            ->setOrder(1);
        $this->getEntityManager()->persist($plugin);
        $this->getEntityManager()->flush();

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->postWithToken(
            '/call/call.Plugin.config.php?id=' . $plugin->getId(),
            [
                'edit' => 'true',
                'tagssummary_timescale' => '3',
            ]
        );

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="' . $plugin->getId() . '"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('<template data-runalyze-command="reload-content"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('Runalyze.reload', (string) $this->Client->getResponse()->getContent());

        $configuration = $this->getEntityManager()
            ->getRepository(PluginConf::class)
            ->findForPluginAndKey($this->idOf($plugin), 'tagssummary_timescale');

        $this->assertInstanceOf(PluginConf::class, $configuration);
        $this->assertSame('3', $configuration->getValue());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testTagsSummaryConfigurationWorksWithoutLegacyPluginClass(): void
    {
        $plugin = new Plugin()
            ->setAccount($this->Account)
            ->setKey('RunalyzePluginPanel_TagsSummary')
            ->setType(Plugin::TYPE_PANEL)
            ->setActive(Plugin::STATE_ACTIVE)
            ->setOrder(1);

        $this->getEntityManager()->persist($plugin);
        $this->getEntityManager()->flush();

        $this->loginClient($this->Client, $this->Account, 'default');

        $this->request('GET', '/call/call.Plugin.config.php?id=' . $plugin->getId());

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(
            'name="tagssummary_timescale"',
            (string) $this->Client->getResponse()->getContent()
        );

        $this->postWithToken('/call/call.Plugin.config.php?id=' . $plugin->getId(), [
            'edit' => 'true',
            'tagssummary_timescale' => '6',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="' . $plugin->getId() . '"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('<template data-runalyze-command="reload-content"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('Runalyze.reload', (string) $this->Client->getResponse()->getContent());

        $configuration = $this->getEntityManager()
            ->getRepository(PluginConf::class)
            ->findForPluginAndKey($this->idOf($plugin), 'tagssummary_timescale');

        $this->assertInstanceOf(PluginConf::class, $configuration);
        $this->assertSame('6', $configuration->getValue());

        $pluginId = $this->idOf($plugin);
        $this->postWithToken('/call/call.Plugin.config.php?id=' . $pluginId . '&active=0');

        $this->assertStatusCode(200, $this->Client);
        $this->getEntityManager()->clear();
        $reloadedPlugin = $this->getEntityManager()->getRepository(Plugin::class)->find($pluginId);
        $this->assertInstanceOf(Plugin::class, $reloadedPlugin);
        $this->assertSame(Plugin::STATE_INACTIVE, $reloadedPlugin->getActive());

        $this->postWithToken('/call/call.Plugin.config.php?id=' . $pluginId . '&active=1');

        $this->assertStatusCode(200, $this->Client);
        $this->getEntityManager()->clear();
        $reloadedPlugin = $this->getEntityManager()->getRepository(Plugin::class)->find($pluginId);
        $this->assertInstanceOf(Plugin::class, $reloadedPlugin);
        $this->assertSame(Plugin::STATE_ACTIVE, $reloadedPlugin->getActive());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testGoalsPanelCanBeInstalledWithoutItsLegacyClass(): void
    {
        $repository = $this->getEntityManager()->getRepository(Plugin::class);
        $existing = $repository->findOneBy([
            'account' => $this->Account,
            'key' => 'RunalyzePluginPanel_Ziele',
        ]);

        $this->assertInstanceOf(Plugin::class, $existing);
        $this->getEntityManager()->remove($existing);
        $this->getEntityManager()->flush();

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->postWithToken('/call/call.Plugin.install.php?key=RunalyzePluginPanel_Ziele');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(
            'The plugin has been successfully installed.',
            (string) $this->Client->getResponse()->getContent()
        );

        $installed = $repository->findOneBy([
            'account' => $this->Account,
            'key' => 'RunalyzePluginPanel_Ziele',
        ]);
        $this->assertInstanceOf(Plugin::class, $installed);
        $this->assertSame(Plugin::TYPE_PANEL, $installed->getType());

        $this->request('GET', '/call/call.Plugin.config.php?id=' . $installed->getId());
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(
            'name="ziel_woche"',
            (string) $this->Client->getResponse()->getContent()
        );
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testGoalsPanelRendersAndPersistsLegacySettingsViaPluginRoutes(): void
    {
        $plugin = $this->getEntityManager()
            ->getRepository(Plugin::class)
            ->findOneBy([
                'account' => $this->Account,
                'key' => 'RunalyzePluginPanel_Ziele',
            ]);
        $this->assertInstanceOf(Plugin::class, $plugin);
        $this->assertSame(Plugin::STATE_INACTIVE, $plugin->getActive());

        $plugin->setActive(Plugin::STATE_ACTIVE);
        $this->getEntityManager()->flush();

        $pluginId = $this->idOf($plugin);
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->request('GET', '/call/call.Plugin.config.php?id=' . $pluginId);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(
            'name="ziel_woche"',
            (string) $this->Client->getResponse()->getContent()
        );

        $this->postWithToken('/call/call.Plugin.config.php?id=' . $pluginId, [
            'edit' => 'true',
            'ziel_show_woche' => '1',
            'ziel_woche' => '100',
            'details' => '0',
        ]);
        $this->assertStatusCode(200, $this->Client);

        $goal = $this->getEntityManager()
            ->getRepository(PluginConf::class)
            ->findForPluginAndKey($pluginId, 'ziel_woche');
        $this->assertInstanceOf(PluginConf::class, $goal);
        $this->assertSame('100', $goal->getValue());

        $hiddenMonth = $this->getEntityManager()
            ->getRepository(PluginConf::class)
            ->findForPluginAndKey($pluginId, 'ziel_show_mon');
        $this->assertInstanceOf(PluginConf::class, $hiddenMonth);
        $this->assertSame('0', $hiddenMonth->getValue());

        $this->request('GET', '/my/plugin/' . $pluginId);
        $this->assertStatusCode(200, $this->Client);
        $html = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('id="bunny_woche"', $html);
        $this->assertStringNotContainsString('id="bunny_mon"', $html);
        $this->assertStringContainsString('Pace', $html);
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testEquipmentConfigurationPersistsSelectedTypeWithoutLegacyPanel(): void
    {
        $plugin = new Plugin()
            ->setAccount($this->Account)
            ->setKey('RunalyzePluginPanel_Equipment')
            ->setType(Plugin::TYPE_PANEL)
            ->setActive(Plugin::STATE_ACTIVE)
            ->setOrder(1);

        $this->getEntityManager()->persist($plugin);
        $this->getEntityManager()->flush();

        $equipmentType = new EquipmentType()
            ->setAccount($this->Account)
            ->setName('Shoes');
        $this->getEntityManager()->persist($equipmentType);
        $this->getEntityManager()->flush();

        $pluginId = $this->idOf($plugin);
        $typeId = $this->idOf($equipmentType);

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->request('GET', '/call/call.Plugin.config.php?id=' . $pluginId);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('name="type"', (string) $this->Client->getResponse()->getContent());

        $this->postWithToken('/call/call.Plugin.config.php?id=' . $pluginId, [
            'edit' => 'true',
            'type' => (string) $typeId,
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="' . $pluginId . '"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('<template data-runalyze-command="reload-content"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('Runalyze.reload', (string) $this->Client->getResponse()->getContent());

        $saved = $this->getEntityManager()->getRepository(PluginConf::class)
            ->findForPluginAndKey($pluginId, 'type');
        $this->assertInstanceOf(PluginConf::class, $saved);
        $this->assertSame((string) $typeId, $saved->getValue());

        $this->postWithToken('/call/call.Plugin.config.php?id=' . $pluginId . '&active=0');
        $this->assertStatusCode(200, $this->Client);
        $this->getEntityManager()->clear();
        $reloaded = $this->getEntityManager()->getRepository(Plugin::class)->find($pluginId);
        $this->assertInstanceOf(Plugin::class, $reloaded);
        $this->assertSame(Plugin::STATE_INACTIVE, $reloaded->getActive());

        $this->postWithToken('/call/call.Plugin.config.php?id=' . $pluginId . '&active=1');
        $this->assertStatusCode(200, $this->Client);
        $this->getEntityManager()->clear();
        $reloaded = $this->getEntityManager()->getRepository(Plugin::class)->find($pluginId);
        $this->assertInstanceOf(Plugin::class, $reloaded);
        $this->assertSame(Plugin::STATE_ACTIVE, $reloaded->getActive());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testSportlerConfigurationWorksWithoutLegacyPanelClass(): void
    {
        $repository = $this->getEntityManager()->getRepository(Plugin::class);
        $plugin = $repository->findOneBy([
            'account' => $this->Account,
            'key' => 'RunalyzePluginPanel_Sportler',
        ]);

        $this->assertInstanceOf(Plugin::class, $plugin);
        $pluginId = $this->idOf($plugin);

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->request('GET', '/call/call.Plugin.config.php?id=' . $pluginId);

        $this->assertStatusCode(200, $this->Client);
        $content = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('name="wunschgewicht"', $content);
        $this->assertStringContainsString('name="plot_points"', $content);
        $this->assertStringContainsString('name="plot_timerange"', $content);
        $this->assertStringContainsString('<div class="w100 block">', $content);

        $this->postWithToken('/call/call.Plugin.config.php?id=' . $pluginId, [
            'edit' => 'true',
            'wunschgewicht' => '75',
            'plot_points' => '12',
            'plot_timerange' => '30',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="' . $pluginId . '"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('<template data-runalyze-command="reload-content"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('Runalyze.reload', (string) $this->Client->getResponse()->getContent());

        foreach ([
            'wunschgewicht' => '75',
            'plot_points' => '12',
            'plot_timerange' => '30',
        ] as $key => $expected) {
            $setting = $this->getEntityManager()->getRepository(PluginConf::class)
                ->findForPluginAndKey($pluginId, $key);
            $this->assertInstanceOf(PluginConf::class, $setting);
            $this->assertSame($expected, $setting->getValue());
        }

        $this->postWithToken('/call/call.Plugin.config.php?id=' . $pluginId . '&active=0');
        $this->assertStatusCode(200, $this->Client);
        $this->getEntityManager()->clear();
        $inactive = $this->getEntityManager()->getRepository(Plugin::class)->find($pluginId);
        $this->assertInstanceOf(Plugin::class, $inactive);
        $this->assertSame(Plugin::STATE_INACTIVE, $inactive->getActive());

        $this->postWithToken('/call/call.Plugin.config.php?id=' . $pluginId . '&active=1');
        $this->assertStatusCode(200, $this->Client);
        $this->getEntityManager()->clear();
        $active = $this->getEntityManager()->getRepository(Plugin::class)->find($pluginId);
        $this->assertInstanceOf(Plugin::class, $active);
        $this->assertSame(Plugin::STATE_ACTIVE, $active->getActive());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testRechenspieleCanBeInstalledAndConfiguredWithoutItsLegacyClass(): void
    {
        $entityManager = $this->getEntityManager();
        $plugins = $entityManager->getRepository(Plugin::class);
        $existing = $plugins->findForAccountAndKey($this->Account, 'RunalyzePluginPanel_Rechenspiele');
        $this->assertInstanceOf(Plugin::class, $existing);
        $entityManager->remove($existing);
        $entityManager->flush();

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->postWithToken('/call/call.Plugin.install.php?key=RunalyzePluginPanel_Rechenspiele');
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('The plugin has been successfully installed.', (string) $this->Client->getResponse()->getContent());

        $plugin = $plugins->findForAccountAndKey($this->Account, 'RunalyzePluginPanel_Rechenspiele');
        $this->assertInstanceOf(Plugin::class, $plugin);
        $this->assertSame(Plugin::TYPE_PANEL, $plugin->getType());
        $id = $this->idOf($plugin);
        $url = '/call/call.Plugin.config.php?id=' . $id;
        $settings = [
            'show_trimpvalues' => '1',
            'show_trimpvalues_extra' => '0',
            'show_vo2max' => '1',
            'show_basicendurance' => '0',
        ];

        $form = $this->Client->xmlHttpRequest('GET', $url);
        $this->assertStatusCode(200, $this->Client);
        foreach (array_keys($settings) as $key) {
            $this->assertCount(1, $form->filter('input[name="' . $key . '"][checked]'));
        }

        $this->postWithToken($url, [
            'edit' => 'true',
            'show_trimpvalues' => '1',
            'show_vo2max' => '1',
        ], true);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="' . $id . '"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('<template data-runalyze-command="reload-content"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('Runalyze.reload', (string) $this->Client->getResponse()->getContent());

        $configuration = $entityManager->getRepository(PluginConf::class);
        foreach ($settings as $key => $value) {
            $this->assertSame($value, $configuration->findForPluginAndKey($id, $key)?->getValue());
        }

        $this->postWithToken($url . '&active=0');
        $this->assertStatusCode(200, $this->Client);
        $entityManager->clear();
        $this->assertSame(Plugin::STATE_INACTIVE, $plugins->find($id)?->getActive());

        $this->postWithToken($url . '&active=1');
        $this->assertStatusCode(200, $this->Client);
        $entityManager->clear();
        $this->assertSame(Plugin::STATE_ACTIVE, $plugins->find($id)?->getActive());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testRechenspieleWindowsRenderWithoutTrainingHistory(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->request('GET', '/plugin/RunalyzePluginPanel_Rechenspiele/window.php');
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="rechenspiele-calculator"', (string) $this->Client->getResponse()->getContent());

        $this->Client->xmlHttpRequest('GET', '/plugin/RunalyzePluginPanel_Rechenspiele/window.plot.php?y=lastyear&m=banister');
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="formlastyearbanister"', (string) $this->Client->getResponse()->getContent());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testRechenspieleShapeWindowRendersAccountLocalYearLimits(): void
    {
        $this->Account->setTimezone(TimezoneIds::idOf('Europe/Berlin'));
        $entityManager = $this->getEntityManager();
        $year = (int) new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin'))->format('Y') - 1;
        $start = new DateTimeImmutable($year . '-01-01 01:00:00', new DateTimeZone('Europe/Berlin'));
        $entityManager->persist(new Conf()->setAccount($this->Account)->setCategory('data')->setKey('START_TIME')->setValue((string) $start->getTimestamp()));
        $running = $entityManager->getRepository(Sport::class)->findInternalIdFor(InternalSport::Running, $this->Account);
        $this->assertInstanceOf(Sport::class, $running);
        $entityManager->persist(new Training()->setAccount($this->Account)->setSport($running)->setTime($start->getTimestamp())->setS(1800)->setDistance(5.0));
        $entityManager->flush();

        $this->loginClient($this->Client, $this->Account, 'default');
        $crawler = $this->Client->xmlHttpRequest('GET', '/plugin/RunalyzePluginPanel_Rechenspiele/window.plot.php?y=' . $year . '&m=tsb');
        $this->assertStatusCode(200, $this->Client);
        $chart = $crawler->filter('[data-runalyze-chart]');
        $this->assertCount(1, $chart);
        $specification = json_decode((string) $chart->attr('data-runalyze-chart'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($start->getTimestamp() * 1000, $specification['xAxis']['min']);
        $this->assertSame($start->setDate($year, 12, 31)->getTimestamp() * 1000, $specification['xAxis']['max']);
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testPrognoseSettingsUsePluginConfigurationWithExistingWindows(): void
    {
        $plugin = $this->getEntityManager()->getRepository(Plugin::class)->findOneBy([
            'account' => $this->Account,
            'key' => 'RunalyzePluginPanel_Prognose',
        ]);

        $this->assertInstanceOf(Plugin::class, $plugin);
        $id = $this->idOf($plugin);

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->request('GET', '/call/call.Plugin.config.php?id=' . $id);

        $this->assertStatusCode(200, $this->Client);
        $content = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('name="distances"', $content);
        $this->assertStringContainsString('name="model"', $content);
        $this->assertStringContainsString('name="use_be"', $content);
        $this->assertStringNotContainsString('VO&lt;sub&gt;2&lt;/sub&gt;max', $content);
        $this->assertStringContainsString('<div class="w100 block">', $content);

        $this->postWithToken('/call/call.Plugin.config.php?id=' . $id, [
            'edit' => 'true',
            'distances' => '5, 10, 21.1',
            'model' => 'cpp',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="' . $id . '"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('<template data-runalyze-command="reload-content"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('Runalyze.reload', (string) $this->Client->getResponse()->getContent());

        foreach ([
            'distances' => '5,10,21.1',
            'model' => 'cpp',
            'use_be' => '0',
        ] as $key => $expected) {
            $setting = $this->getEntityManager()->getRepository(PluginConf::class)
                ->findForPluginAndKey($id, $key);
            $this->assertInstanceOf(PluginConf::class, $setting);
            $this->assertSame($expected, $setting->getValue());
        }

        $this->postWithToken('/call/call.Plugin.config.php?id=' . $id . '&active=0');
        $this->assertStatusCode(200, $this->Client);
        $this->getEntityManager()->clear();
        $disabled = $this->getEntityManager()->getRepository(Plugin::class)->find($id);
        $this->assertInstanceOf(Plugin::class, $disabled);
        $this->assertSame(Plugin::STATE_INACTIVE, $disabled->getActive());

        $this->postWithToken('/call/call.Plugin.config.php?id=' . $id . '&active=1');
        $this->assertStatusCode(200, $this->Client);
        $this->getEntityManager()->clear();
        $enabled = $this->getEntityManager()->getRepository(Plugin::class)->find($id);
        $this->assertInstanceOf(Plugin::class, $enabled);
        $this->assertSame(Plugin::STATE_ACTIVE, $enabled->getActive());

        $this->request('GET', '/plugin/RunalyzePluginPanel_Prognose/window.php');
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="prognosis-calculator"', (string) $this->Client->getResponse()->getContent());

        $this->request('GET', '/plugin/RunalyzePluginPanel_Prognose/window.plot.php?distance=10');
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('formverlauf_10', (string) $this->Client->getResponse()->getContent());
    }

    public function testPluginDisplayActionRequiresAuthentication(): void
    {
        $this->request('GET', '/my/plugin/999999999');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testPluginDisplayActionShowsNotFoundMessageForAnUnknownPluginId(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->request('GET', '/my/plugin/999999999');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('could not be found', (string) $this->Client->getResponse()->getContent());
    }
}
