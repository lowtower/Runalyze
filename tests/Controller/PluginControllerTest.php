<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Component\Account\Gender;
use App\Component\Account\TimezoneIds;
use App\Component\Activity\Weather\WeatherCondition;
use App\Component\Dataset\DatasetKey;
use App\Component\Sport\InternalSport;
use App\Entity\Account;
use App\Entity\Conf;
use App\Entity\Dataset;
use App\Entity\Equipment;
use App\Entity\EquipmentType;
use App\Entity\Plugin;
use App\Entity\PluginConf;
use App\Entity\Raceresult;
use App\Entity\Route;
use App\Entity\Sport;
use App\Entity\Tag;
use App\Entity\Training;
use App\Entity\Type;
use App\Services\PluginInstallationManager;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use DateTimeImmutable;
use DateTimeZone;
use Runalyze\AgeGrade\Lookup;
use Runalyze\AgeGrade\Table\FemaleTable;
use Runalyze\Plugins\Statistics\Wettkampf\RaceStatisticsPresenter;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\InputBag;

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

        if ($xhr) {
            return $this->Client->xmlHttpRequest('POST', $uri, $data);
        }

        $page = $this->Client->request('POST', $uri, $data);
        if (! $this->Client->getResponse()->isRedirection()) {
            return $page;
        }

        $this->assertStatusCode(303, $this->Client);

        return $this->Client->followRedirect();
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
        $install = '/settings/plugins/install?key=RunalyzePluginStat_MonthlyStats';

        $this->request('GET', $install);
        $this->assertStatusCode(405, $this->Client);

        foreach ([$plugin, $panel] as $installation) {
            $url = '/settings/plugins/config?id=' . $installation->getId() . '&active=0';
            $state = $installation->getActive();

            $page = $this->Client->request('GET', $url);
            $this->assertStatusCode(200, $this->Client);
            $this->assertCount(2, $page->filter('main#page form:not(.ajax) input[name="_token"]'));
            $this->assertCount(1, $page->filter('main#page form[action$="active=0"] button[type="submit"]'));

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
        $this->request('POST', '/settings/plugins/install?key=SomethingIrrelevant');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testMonthlyStatisticsCanBeInstalledConfiguredAndReloaded(): void
    {
        $key = 'RunalyzePluginStat_MonthlyStats';
        $overview = '/settings/plugins';
        $this->loginClient($this->Client, $this->Account, 'default');

        $page = $this->Client->request('GET', $overview);
        $this->assertStatusCode(200, $this->Client);
        $form = $page->filter('main#page form[action="/settings/plugins/install?key=' . $key . '"]');
        $this->assertCount(1, $form);
        $this->assertCount(1, $page->filter('button[type="submit"][form="' . $form->attr('id') . '"]'));

        $this->Client->submit($form->form());
        $this->assertStatusCode(303, $this->Client);
        $this->assertSame($overview, $this->Client->getResponse()->headers->get('Location'));
        $confirmation = $this->Client->followRedirect();
        $this->assertStringContainsString('successfully installed', $confirmation->filter('main#page .flash-messages')->text());
        $this->Client->reload();
        $this->assertStatusCode(200, $this->Client);

        $plugin = $this->getEntityManager()->getRepository(Plugin::class)->findOneBy([
            'account' => $this->Account,
            'key' => $key,
        ]);
        $this->assertInstanceOf(Plugin::class, $plugin);
        $this->assertSame(Plugin::TYPE_STAT, $plugin->getType());
        $id = $this->idOf($plugin);
        $configuration = '/settings/plugins/config?id=' . $id;

        $this->request('GET', $overview);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('plugin_modus_' . $id, (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('href="settings/plugins/config?id=' . $id . '"', (string) $this->Client->getResponse()->getContent());

        $this->postWithToken($configuration . '&active=0');
        $this->assertStatusCode(200, $this->Client);
        $html = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('There are no settings.', $html);
        $this->assertStringContainsString('Activate plugin', $html);
        $this->assertStringNotContainsString('<template data-runalyze-command="reload-content"></template>', $html);
        $this->assertStringNotContainsString('Runalyze.reload', $html);

        foreach (['99', 'abc'] as $invalidState) {
            $this->postWithToken($configuration . '&active=' . $invalidState);
            $this->assertStatusCode(400, $this->Client);
        }

        $this->postWithToken($configuration . '&active=2');
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Deactivate plugin', (string) $this->Client->getResponse()->getContent());

        $this->request('GET', '/analysis?pluginid=' . $id);
        $this->assertStatusCode(200, $this->Client);
        $html = (string) $this->Client->getResponse()->getContent();
        $this->assertStringNotContainsString('/plugin/' . $id . '"', $this->Client->getCrawler()->filter('#statistics-nav')->html());
        $this->assertStringContainsString('monthly-statistics', $html);

        $this->Client->xmlHttpRequest('GET', '/plugin/' . $id . '?sport=all&dat=n');
        $this->assertStatusCode(200, $this->Client);
        $html = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('monthly-statistics', $html);
        $this->assertStringContainsString('data-filter="sport"', $html);
        $this->assertStringNotContainsString('<!DOCTYPE html>', $html);

        $this->Client->xmlHttpRequest('GET', '/plugin/' . $id . '?sport[]=all');
        $this->assertStatusCode(400, $this->Client);

        $this->loginClient($this->Client, $this->registerUniqueAccount(), 'default');
        $this->Client->xmlHttpRequest('GET', '/plugin/' . $id);
        $this->assertStatusCode(200, $this->Client);
        $html = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('The plugin could not be found.', $html);
        $this->assertStringNotContainsString('monthly-statistics', $html);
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
        $configuration = $this->postWithToken('/settings/plugins/install?key=' . $key);
        $this->assertStatusCode(200, $this->Client);

        $installed = $repository->findOneBy($criteria);
        $this->assertInstanceOf(Plugin::class, $installed);
        $this->assertSame(Plugin::TYPE_STAT, $installed->getType());
        $id = $this->idOf($installed);
        $href = '/settings/plugins/config?id=' . $id;
        $this->assertStringEndsWith($href, $this->Client->getRequest()->getUri());
        $this->assertStringContainsString('successfully installed', $configuration->filter('main#page .flash-messages')->text());

        $overview = $this->Client->request('GET', '/settings/plugins');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $overview->filter('li[id="' . $id . '_tr"] a:not(.window)[href="' . $href . '"]'));

        $this->assertCount(1, $configuration->filter('input[name="show_extreme_times"]'));
    }

    public function testPluginInstallActionRejectsAnUnrecognizedKey(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->postWithToken('/settings/plugins/install?key=ThisPluginDirectoryDoesNotExist');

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
        $this->request('GET', '/analysis?pluginid=' . $id);
        $this->assertStatusCode(200, $this->Client);
        $html = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('Training partner: ' . $year, $html);
        $this->assertStringContainsString('Cycling partner', $html);
        $this->assertStringNotContainsString('Other account partner', $html);

        $page = $this->Client->xmlHttpRequest('GET', '/plugin/' . $id . '?sport=' . $runningId . '&jahr=' . $year);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Training partner: ' . $running->getName() . ', ' . $year, $page->filter('#statistic h1')->text());
        $rows = $page->filter('.statistics-container tbody tr');
        $this->assertCount(2, $rows);
        $this->assertSame('2x', $rows->eq(0)->filter('th')->text());
        $this->assertSame('Alice', $rows->eq(0)->filter('a')->text());
        $this->assertSame('1x', $rows->eq(1)->filter('th')->text());
        $this->assertEqualsCanonicalizing([$name, '123'], $rows->eq(1)->filter('a')->each(static fn ($link): string => $link->text()));
        $link = $rows->eq(1)->selectLink($name)->getNode(0);
        $this->assertInstanceOf(\DOMElement::class, $link);
        $this->assertNotContains('window', explode(' ', $link->getAttribute('class')));
        $uri = $link->getAttribute('href');
        $this->assertSame('/search', parse_url($uri, PHP_URL_PATH));
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $this->assertSame([
            'get' => 'true',
            'partner' => $name,
            'opt' => [
                'partner' => 'like',
            ],
        ], $query);
        $this->assertSame(['4x', '2x', '50'], $page->filter('.partner-share strong')->each(static fn ($node): string => $node->text()));
        $this->assertSame([$running->getName(), (string) $year], $page->filter('[data-filter] a[aria-current]')->each(static fn ($node): string => $node->text()));

        $this->Client->xmlHttpRequest('GET', '/plugin/' . $id . '?sport=' . $runningId . '&jahr=-1');
        $this->assertStatusCode(200, $this->Client);
        $html = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('Previous year', $html);
        $this->assertStringContainsString('Next year', $html);

        $this->Client->xmlHttpRequest('GET', '/plugin/' . $id . '?sport=' . $runningId . '&jahr=' . ($year - 2));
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
        $display = '/plugin/' . $id;
        $config = '/settings/plugins/config?id=' . $id;
        $settings = $entityManager->getRepository(PluginConf::class);
        $savedTag = static fn (): string => $settings->findValuesForPlugins([$id])[$id]['tag'];
        $this->loginClient($this->Client, $account, 'default');
        $dashboard = $this->Client->request('GET', '/analysis?pluginid=' . $id);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Tag analysis: ' . $running->getName(), (string) $this->Client->getResponse()->getContent());
        $rows = $dashboard->filter('.statistics-container tbody tr');
        $this->assertCount(2, $rows);
        $this->assertSame('2025', $rows->eq(0)->filter('th')->text());
        $this->assertSame('2x', $rows->eq(0)->filter('td[data-label=Oct]')->text());
        $this->assertSame('2024', $rows->eq(1)->filter('th')->text());
        $this->assertSame('1x', $rows->eq(1)->filter('td[data-label=Feb]')->text());
        $this->assertSame('Tag: Trail & <Hill>', $dashboard->filter('.statistics-container h2')->text());

        $filtered = $this->Client->xmlHttpRequest('GET', $display . '?sport=-1&jahr=2025');
        $this->assertStatusCode(200, $this->Client);
        $rows = $filtered->filter('.statistics-container tbody tr');
        $this->assertCount(1, $rows);
        $this->assertSame('3x', $rows->filter('td[data-label=Oct]')->text());

        $tagLink = $filtered->filter('[data-filter=dat]')->selectLink('Intervals');
        $changed = $this->Client->xmlHttpRequest('GET', (string) $tagLink->attr('href'));
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('No activities found.', $changed->filter('.statistics-container p')->text());
        $this->assertSame('Intervals', $changed->filter('[data-filter=dat] a[aria-current]')->text());
        $this->assertSame((string) $intervals->getId(), $savedTag());

        foreach (['dat=' . $foreign->getId(), 'dat[]=1', 'dat=invalid'] as $query) {
            $this->Client->xmlHttpRequest('GET', $display . '?' . $query);
            $this->assertStatusCode(200, $this->Client);
            $this->assertSame((string) $intervals->getId(), $savedTag());
        }

        $options = $this->postWithToken($config . '&active=0', xhr: true);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Activate plugin', $options->filter('form[action*="active="] button[type=submit]')->text());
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
    public function testStatisticsShareTheSportAndThePeriodUntilTheLogout(): void
    {
        $sport = $this->getEntityManager()->getRepository(Sport::class)->findAllFor($this->Account)[1];
        $link = fn (string $key): string => '/plugin/' . $this->findPluginOf($this->Account, 'RunalyzePluginStat_' . $key)->getId();
        $shownFilters = fn (): array => $this->Client->request('GET', $link('Wetter'))
            ->filter(':is([data-filter=sport], [data-filter=jahr]) a[aria-current]')
            ->each(static fn ($node): string => $node->text());
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', $link('Trainingszeiten') . '?sport=' . $sport->getId() . '&jahr=-1');
        $records = $this->Client->request('GET', $link('Rekorde'));
        $this->assertSame('All years', $records->filter('[data-filter=jahr] a[aria-current]')->text());
        $this->Client->request('GET', (string) $records->filter('[data-filter=jahr]')->selectLink('Last 6 months')->attr('href'));
        $this->Client->request('GET', '/dashboard');

        $this->assertSame([$sport->getName(), 'Last 6 months'], $shownFilters());

        $this->Client->request('GET', '/logout');
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->assertNotContains('Last 6 months', $shownFilters());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    #[\PHPUnit\Framework\Attributes\TestWith(['MonthlyStats', 'all', 'Wetter'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['Analyse', '-1', 'MonthlyStats'])]
    public function testStatisticsShareTheChoiceOfAllSports(string $from, string $value, string $to): void
    {
        $this->getEntityManager()->persist(new Plugin()->setAccount($this->Account)->setKey('RunalyzePluginStat_MonthlyStats')
            ->setType(Plugin::TYPE_STAT)->setActive(Plugin::STATE_ACTIVE)->setOrder(99));
        $this->getEntityManager()->flush();
        $link = fn (string $key): string => '/plugin/' . $this->findPluginOf($this->Account, 'RunalyzePluginStat_' . $key)->getId();
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', $link($from) . '?sport=' . $value);
        $page = $this->Client->request('GET', $link($to));

        $this->assertSame('All sports', $page->filter('[data-filter=sport] a[aria-current]')->text());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testTagStatisticsSavesTheFirstSelection(): void
    {
        $entityManager = $this->getEntityManager();
        $plugin = $this->findPluginOf($this->Account, 'RunalyzePluginStat_Tag');
        $this->loginClient($this->Client, $this->Account, 'default');
        $display = '/plugin/' . $plugin->getId();

        $page = $this->Client->xmlHttpRequest('GET', $display);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Please choose a tag.', $page->filter('.statistics-container [role=status]')->text());
        $this->assertSame(['sport'], $page->filter('[data-filter]')->extract(['data-filter']));

        $tag = new Tag()->setAccount($this->Account)->setTag('Intervals');
        $entityManager->persist($tag);
        $entityManager->flush();

        $tagMenu = $this->Client->xmlHttpRequest('GET', $display)->filter('[data-filter=dat]');
        $this->assertStringContainsString('Please choose a tag.', $tagMenu->filter('summary')->text());

        $this->Client->xmlHttpRequest('GET', (string) $tagMenu->selectLink('Intervals')->attr('href'));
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
        $display = '/plugin/' . $id;
        $page = $this->Client->request('GET', '/analysis?pluginid=' . $id);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Elevation: ' . $running->getName() . ', All years', (string) $this->Client->getResponse()->getContent());

        $monthly = $page->filter('#elevation-months tbody tr');
        $this->assertCount(2, $monthly);
        $january = $monthly->eq(1)->filter('td[data-label=Jan] a');
        $this->assertSame("750\u{00a0}m", $january->text());
        $this->assertSame("750\u{00a0}m", $monthly->eq(1)->filter('td')->last()->text());
        parse_str((string) parse_url((string) $january->attr('href'), PHP_URL_QUERY), $search);
        $this->assertSame('2025-01-01', $search['date-from']);
        $this->assertSame('2025-01-31', $search['date-to']);
        $this->assertSame('elevation', $search['search-sort-by']);

        $ranking = fn (string $key): Crawler => $this->Client->request('GET', $display . '?dat=' . $key)->filter('#elevation-ranking tbody tr')->first();
        $this->assertSame(['Most elevation', 'Steepest routes', 'Highest Climb Score'], $page->filter('[data-filter=dat] a')->each(static fn ($link): string => $link->text()));
        $highestRow = $page->filter('#elevation-ranking tbody tr')->first();
        $this->assertSame('Long climb', $highestRow->filter('a.training')->text());
        $this->assertSame("1.000\u{00a0}m", $highestRow->filter('td')->eq(2)->text());
        $steepestRow = $ranking('grade');
        $this->assertSame('Short & <Steep> Hill & <repeat>', $steepestRow->filter('td')->first()->text());
        $this->assertSame("15\u{00a0}%", $steepestRow->filter('td')->eq(3)->text());
        $weekLink = $steepestRow->filter('a[rel=week-link]');
        $this->assertSame('05.01.2025', $weekLink->text());
        $this->assertSame('/calendar', parse_url((string) $weekLink->attr('href'), PHP_URL_PATH));
        $this->assertNull($weekLink->attr('onclick'));
        parse_str((string) parse_url((string) $weekLink->attr('href'), PHP_URL_QUERY), $week);
        $this->assertSame((string) strtotime('2024-12-30 UTC'), $week['start']);
        $this->assertSame((string) strtotime('2025-01-05 23:59:59 UTC'), $week['end']);
        $scoreRow = $ranking('cs');
        $this->assertSame('Manual climb', $scoreRow->filter('a.training')->text());
        $this->assertSame(['', '', ''], $scoreRow->filter('td')->slice(2, 3)->each(static fn ($cell): string => $cell->text()));
        $this->assertSame('19.9', $scoreRow->filter('td')->last()->text());
        $this->assertStringEndsWith('/climb-score', (string) $scoreRow->filter('td:last-child a')->attr('href'));

        $filtered = $this->Client->xmlHttpRequest('GET', $display . '?sport=-1&jahr=2025');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $filtered->filter('#elevation-months'));
        $this->assertCount(5, $filtered->filter('#elevation-ranking tbody tr'));
        $this->assertStringContainsString('Cycling climb', $filtered->filter('#elevation-ranking')->text());
        $this->assertStringNotContainsString('Other account climb', $filtered->filter('#elevation-ranking')->text());
        $this->assertStringNotContainsString('Flat session', $filtered->filter('#elevation-ranking')->text());

        $lastSixMonths = $this->Client->xmlHttpRequest('GET', $display . '?sport=-1&jahr=6');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Elevation: Last 6 months', $lastSixMonths->filter('#statistic h1')->text());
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
        $display = '/plugin/' . $plugin->getId();

        $empty = $this->Client->xmlHttpRequest('GET', $display . '?sport=' . $cycling->getId());
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $empty->filter('.statistics-container table'));
        $this->assertSame('No routes found.', $empty->filter('#elevation-ranking p')->text());

        $imperial = $this->Client->xmlHttpRequest('GET', $display . '?sport=-1');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame("328\u{00a0}ft", $imperial->filter('#elevation-months tbody a')->text());
        $this->assertSame('unlabeled', $imperial->filter('#elevation-ranking a.training')->text());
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
        $view = $this->Client->request('GET', '/analysis?pluginid=' . $id);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Records: ' . $year, $view->filter('#statistic h1')->text());
        $sections = $view->filter('.statistics-container section');
        $this->assertSame(
            ['Fastest activities', 'Longest activities', 'Most kilometers'],
            $sections->filter('h2')->each(static fn ($node): string => $node->text())
        );
        $fastest = $sections->eq(0)->filter('.record-row')->first()->filter('a.training');
        $this->assertSame(
            array_map(static fn (string $key): string => (string) $activities[$key]->getId(), ['longer_fast', 'shorter_fast', 'longest']),
            $fastest->each(static fn ($node): ?string => $node->attr('rel'))
        );
        $this->assertSame("4:00\u{A0}min/km", $fastest->first()->filter('span')->first()->text());
        $this->assertSame('/activity/' . $activities['longer_fast']->getId(), $fastest->first()->attr('href'));
        $cyclingRecord = $sections->eq(0)->filter('.record-row')->eq(1)->filter('a.training');
        $this->assertSame((string) $activities['cycling']->getId(), $cyclingRecord->attr('rel'));
        $this->assertSame("30,0\u{00a0}km/h", $cyclingRecord->filter('span')->first()->text());

        $longest = $sections->eq(1)->filter('.record-row')->first()->filter('a.training');
        $this->assertSame((string) $activities['longest']->getId(), $longest->first()->attr('rel'));
        $this->assertSame('30:00', $longest->last()->filter('span')->first()->text());
        $this->assertCount(0, $sections->filter('a[rel=year-link]'));
        $this->assertSame("33,000\u{00a0}km", $sections->filter('a[rel=month-link] span')->first()->text());

        $allYears = $view->filter('[data-filter=jahr]')->selectLink('All years');
        $all = $this->Client->xmlHttpRequest('GET', (string) $allYears->attr('href'));
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame("40,000\u{00a0}km", $all->filter('.statistics-container a[rel=year-link] span')->first()->text());
        $this->assertCount(0, $all->filter('.statistics-container .training[rel="' . $activities['other_account']->getId() . '"]'));

        $empty = $this->Client->xmlHttpRequest('GET', '/plugin/' . $id . '?jahr=' . ($year - 2));
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame(array_fill(0, 3, 'No data available'), $empty->filter('.statistics-container section p')->each(static fn ($node): string => $node->text()));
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
        $display = '/plugin/' . $plugin->getId();
        $allYears = $this->Client->xmlHttpRequest('GET', $display . '?jahr=-1');
        $this->assertStatusCode(200, $this->Client);
        $week = $allYears->filter('.statistics-container a[rel=week-link]')->first();
        $this->assertSame(["21,000\u{00a0}km", 'Week 1 2025'], $week->filter('span')->each(static fn ($node): string => $node->text()));
        $this->assertSame('/calendar', parse_url((string) $week->attr('href'), PHP_URL_PATH));
        $this->assertNull($week->attr('onclick'));
        parse_str((string) parse_url((string) $week->attr('href'), PHP_URL_QUERY), $weekBounds);
        $this->assertSame((string) strtotime('2024-12-29 UTC'), $weekBounds['start']);
        $this->assertSame((string) strtotime('2025-01-04 23:59:59 UTC'), $weekBounds['end']);

        $calendarYear = $this->Client->xmlHttpRequest('GET', $display . '?jahr=2025');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame("11,000\u{00a0}km", $calendarYear->filter('.statistics-container a[rel=week-link] span')->first()->text());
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
        $dashboard = $this->Client->request('GET', '/analysis?pluginid=' . $id . '&jahr=2025');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Training times: 2025', $dashboard->filter('#statistic h1')->text());
        $this->assertCount(2, $dashboard->filter('#daytime, #weekday'));
        $daytime = $this->chartData($dashboard, 'daytime');
        $weekday = $this->chartData($dashboard, 'weekday');
        $runningHours = $daytime[$running->getName()];
        $this->assertSame([0, 0.5], $runningHours[0]);
        $this->assertSame([23, 0.5], $runningHours[23]);
        $this->assertEqualsWithDelta(1.5, array_sum(array_column($runningHours, 1)), PHP_FLOAT_EPSILON);
        $this->assertSame([[0, 1.0], [1, 0.5], [2, 0.5]], array_slice($weekday[$running->getName()], 0, 3));
        $this->assertSame([2, 0.25], $daytime['Ride & <Hill>'][2]);
        $this->assertSame(['23:30', '02:00'], $dashboard->filter('#nightly-activities strong')->each(static fn ($node): string => $node->text()));
        $this->assertSame('most extreme', $dashboard->filter('.statistics-container p em')->text());
        $weekLink = $dashboard->filter('.statistics-container a[rel=week-link]')->first();
        $this->assertSame('/calendar', parse_url((string) $weekLink->attr('href'), PHP_URL_PATH));
        $this->assertNull($weekLink->attr('onclick'));

        $display = '/plugin/' . $id . '?jahr=2025&sport=' . $cycling->getId();
        $shortSport = $this->Client->xmlHttpRequest('GET', $display);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('02:10', $shortSport->filter('#nightly-activities strong')->text());
        $this->assertCount(1, $this->chartData($shortSport, 'daytime'));

        $config = '/settings/plugins/config?id=' . $id;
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
        $this->assertCount(0, $withoutNightList->filter('#nightly-activities'));
        $this->assertCount(1, $withoutNightList->filter('#daytime[data-runalyze-chart]'));
        $this->postWithToken($config, [
            'edit' => 'true',
            'show_extreme_times' => '1',
        ], true);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('1', $settings->findValuesForPlugins([$id])[$id]['show_extreme_times']);

        $empty = $this->Client->xmlHttpRequest('GET', '/plugin/' . $id . '?jahr=2023');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $empty->filter('#nightly-activities'));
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
        $dashboard = $this->Client->request('GET', '/analysis?pluginid=' . $id . '&jahr=2025');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame($running->getName() . ' 2025', $dashboard->filter('#statistic h1')->text());
        $tables = $dashboard->filter('.analysis-table');
        $this->assertSame(['Training types', 'Pace Zones*', 'Heart Rate Zones*'], $tables->filter('h2')->each(static fn ($node): string => $node->text()));
        $fastRuns = $tables->eq(0)->filter('tbody tr')->reduce(static fn ($row): bool => $row->filter('th')->text() === 'Run & <fast>');
        $this->assertSame('40.0 %', $fastRuns->filter('td[data-label=Jan]')->text());
        $this->assertStringContainsString('bg-primary/10', (string) $fastRuns->filter('td[data-label=Jan]')->attr('class'));
        $this->assertStringContainsString('up to 7:15', $tables->eq(1)->filter('tbody tr')->first()->text());
        $pulseRows = $tables->eq(2)->filter('tbody tr')->each(static fn ($node): array => [
            $node->filter('th')->text(),
            $node->filter('td span')->each(static fn ($cell): string => $cell->text()),
        ]);
        $this->assertContains(['0 to 68 %', ['60.0 %', '46.9 %']], $pulseRows);
        $this->assertContains(['74 to 80 %', ['40.0 %', '100.0 %', '53.1 %']], $pulseRows);

        $display = '/plugin/' . $id;
        $distances = $this->Client->xmlHttpRequest('GET', $display . '?jahr=2025&sport=' . $running->getId() . '&dat=km');
        $this->assertStatusCode(200, $this->Client);
        $fastRuns = $distances->filter('.analysis-table')->eq(0)->filter('tbody tr')->reduce(static fn ($row): bool => $row->filter('th')->text() === 'Run & <fast>');
        $this->assertSame("2\u{00a0}km", $fastRuns->filter('td[data-label=Jan]')->text());
        $this->assertStringContainsString('bg-primary/20', (string) $fastRuns->filter('td[data-label=Jan]')->attr('class'));
        $this->assertStringContainsString('dat=km', $distances->selectLink('Year on year')->link()->getUri());
        $cyclingAnalysis = $this->Client->xmlHttpRequest('GET', $distances->selectLink($cycling->getName())->link()->getUri());
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame(
            ['1x, 16:40', '1x, 13:20'],
            $cyclingAnalysis->filter('.analysis-table')->eq(1)->filter('tbody tr:not(.summary) td[data-label=Jan] span')->each(static fn ($node): ?string => $node->attr('title'))
        );

        $years = $this->Client->xmlHttpRequest('GET', $display . '?jahr=-1&dat=s&sport=' . $running->getId());
        $this->assertStatusCode(200, $this->Client);
        $headers = $years->filter('.analysis-table')->first()->filter('thead th');
        $this->assertSame(['2024', '2025'], $headers->slice(1, 2)->each(static fn ($node): string => $node->text()));
        $this->assertSame('10:00', $years->filter('.analysis-table')->first()->filter('tbody tr')->first()->filter('td[data-label="2024"]')->text());

        $config = '/settings/plugins/config?id=' . $id;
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
        $this->assertSame('Pace Zones*', $paceOnly->filter('.analysis-table h2')->text());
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
        $url = '/plugin/' . $plugin->getId() . '?sport=' . $sport->getId();
        $analysis = $this->Client->xmlHttpRequest('GET', $url . '&jahr=6&dat=km');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $analysis->selectLink('by distance'));
        $this->assertCount(2, $analysis->filter('.analysis-table'));
        $pulseTable = $analysis->filter('.analysis-table')->eq(1);
        $this->assertCount(14, $pulseTable->filter('thead th'));
        $this->assertSame($start->format('M'), $pulseTable->filter('thead th')->eq(1)->text());
        $this->assertSame($today->format('M'), $pulseTable->filter('thead th')->eq(6)->text());
        $cells = $pulseTable->filter('tbody tr')->reduce(static fn ($node): bool => $node->filter('th')->text() === '65 to 70 %')->filter('td');
        $this->assertSame('1x, 15:00', $cells->eq(0)->filter('span')->attr('title'));
        $this->assertSame('1x, 10:00', $cells->eq(5)->filter('span')->attr('title'));
        $this->assertSame('2x, 25:00', $cells->last()->filter('span')->attr('title'));

        $empty = $this->Client->xmlHttpRequest('GET', $url . '&jahr=2000&dat=invalid');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame(
            ['No data available.', 'No data available.'],
            $empty->filter('.analysis-table p')->each(static fn ($node): string => $node->text())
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
        $dashboard = $this->Client->request('GET', '/analysis?pluginid=' . $id . '&jahr=2025&sport=' . $running->getId());
        $this->assertStatusCode(200, $this->Client);
        $tables = $dashboard->filter('#statistic .statistics-container table');
        $this->assertCount(3, $tables);
        $this->assertSame('2x', $tables->first()->filter('tbody td')->eq(0)->text());
        $this->assertSame("12.00\u{00a0}km", $tables->first()->filter('tbody td')->eq(2)->text());
        $search = $tables->first()->selectLink('City & <Park> - Potsdam')->link()->getUri();
        parse_str((string) parse_url($search, PHP_URL_QUERY), $parameters);
        $this->assertSame('City & <Park> - Potsdam', $parameters['route']);
        $this->assertSame(['2x', 'City & <Park>', '2x', 'Potsdam'], $tables->eq(1)->filter('tbody :is(th, td)')->each(static fn ($cell): string => $cell->text()));
        $networkLink = $dashboard->selectLink('Open route network')->link()->getUri();
        $this->assertStringContainsString('/plugin/routes/network', $networkLink);
        parse_str((string) parse_url($networkLink, PHP_URL_QUERY), $parameters);
        $this->assertSame([
            'sport' => (string) $running->getId(),
            'y' => '2025',
        ], $parameters);

        $display = '/plugin/' . $id;
        $all = $this->Client->xmlHttpRequest('GET', $display . '?jahr=-1&sport=-1');
        $this->assertStatusCode(200, $this->Client);
        $places = $all->filter('.statistics-container table')->eq(1)->filter('tbody :is(th, td)')->each(static fn ($cell): string => $cell->text());
        $this->assertSame(['5x', 'Lake', '2x', 'Potsdam', '1x', 'City & <Park>', '1x', 'Saved town'], $places);
        $this->assertStringNotContainsString('Private town', (string) $this->Client->getResponse()->getContent());
        $rare = $all->filter('.statistics-container table')->eq(2);
        $this->assertSame(['City & <Park>', 'Saved town'], $rare->filter('tbody tr')->first()->filter('a')->each(static fn ($link): string => $link->text()));
        $this->assertCount(0, $rare->selectLink('Lake'));
        $this->assertSame('You have visited 4 different places.', $all->filter('.city-count')->text());

        $config = '/settings/plugins/config?id=' . $id;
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
        $url = '/plugin/routes/network';
        $this->Client->request('GET', $url);
        $this->assertStatusCode(302, $this->Client);
        $this->loginClient($this->Client, $account, 'default');
        $window = $this->Client->xmlHttpRequest('GET', $url . '?y=2025&posint=2&sport=' . $runningId);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Route network', $window->filter('h1')->text());
        $this->assertCount(1, $window->filter('#map-routenet'));
        $this->assertStringContainsString('Positions 8.', $window->filter('.network-note')->text());
        $this->assertStringContainsString('Limit 500.', $window->filter('.network-note')->text());
        $this->assertSame(['2', $running->getName(), '2025'], $window->filter('[data-filter] a[aria-current]')->each(static fn ($item): string => $item->text()));
        $menus = $window->filter('[data-filter]');
        $this->assertCount(3, $menus);
        $this->assertCount(5, $menus->eq(0)->filter('a'));
        $this->assertGreaterThanOrEqual(3, $menus->eq(1)->filter('a')->count());
        $this->assertGreaterThanOrEqual(5, $menus->eq(2)->filter('a')->count());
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
        [[$south, $west], [$north, $east]] = $map['bounds'];
        $this->assertEqualsWithDelta(48.10, $south, 0.000001);
        $this->assertEqualsWithDelta(52.5018, $north, 0.000001);
        $this->assertEqualsWithDelta(11.50, $west, 0.000001);
        $this->assertEqualsWithDelta(13.3018, $east, 0.000001);
        foreach ($map['routes'] as $mapRoute) {
            $this->assertFalse($mapRoute['routeOptions']['autofit']);
            $this->assertArrayNotHasKey('options', $mapRoute['routeOptions']);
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
        $this->assertStringContainsString('Limit 1250.', $direct->filter('.network-note')->text());
        $this->assertStringContainsString('Last year', (string) $this->Client->getResponse()->getContent());
        $this->assertStringContainsString('Bike course', (string) $this->Client->getResponse()->getContent());
        $empty = $this->Client->xmlHttpRequest('GET', $url . '?y=2000&posint=invalid');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $empty->filter('#map-routenet'));
        $this->assertSame('There are no routes matching the criterias.', $empty->filter('.statistics-container [role=status]')->text());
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
            if ($equipment instanceof \App\Entity\Equipment) {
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
        $dashboard = $this->Client->request('GET', '/analysis?pluginid=' . $id . '&jahr=2025&sport=' . $running->getId());
        $this->assertStatusCode(200, $this->Client);
        $monthly = $dashboard->filter('#statistic .weather-months');
        $this->assertSame(['Temperature', "5\u{00a0}°C", "-5\u{00a0}°C"], $monthly->filter('tbody tr')->first()->filter('th, td')->slice(0, 3)->each(static fn ($cell): string => $cell->text()));
        $sunny = $monthly->filter('tbody tr')->reduce(static fn ($row): bool => $row->filter('i.weather-sun')->count() > 0);
        $this->assertSame(['1x', '1x'], $sunny->filter('td')->slice(0, 2)->each(static fn ($cell): string => $cell->text()));
        $equipment = $monthly->filter('tbody tr')->last()->filter('th, td')->slice(0, 3)->each(static fn ($cell): string => $cell->text());
        $this->assertSame(['Shoes <winter>', '2x', '2x'], $equipment);
        $this->assertSame(
            ['Shoes <winter>', "-5\u{00a0}°C to 10\u{00a0}°C", "Ø 2\u{00a0}°C"],
            $dashboard->filter('.weather-equipment li > span')->each(static fn ($cell): string => $cell->text())
        );
        $extremes = $dashboard->filter('.weather-extremes a.training');
        $this->assertSame((string) $activities[1]->getId(), $extremes->first()->attr('rel'));
        $this->assertSame('01.01.2025', $extremes->first()->text());
        $this->assertStringNotContainsString('99', $dashboard->filter('.weather-extremes')->text());
        $this->assertSame('/plugin/weather/temperatures', $dashboard->filter('a[aria-label="Show temperature plots"]')->attr('href'));
        $this->assertSame(['dat', 'sport', 'jahr'], $dashboard->filter('[data-filter]')->extract(['data-filter']));

        $display = '/plugin/' . $id . '?jahr=2025';
        $settings = $entityManager->getRepository(PluginConf::class);
        $this->Client->xmlHttpRequest('GET', $display . '&dat=' . $foreignType->getId());
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame($typeId, $settings->findValuesForPlugins([$id])[$id]['equipment_type']);
        $this->assertStringNotContainsString('Private equipment', (string) $this->Client->getResponse()->getContent());
        $cleared = $this->Client->xmlHttpRequest('GET', $display . '&dat=0');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $cleared->filter('.weather-equipment'));
        $this->assertSame('0', $settings->findValuesForPlugins([$id])[$id]['equipment_type']);
        $this->postWithToken('/settings/plugins/config?id=' . $id, [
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

        $url = '/plugin/weather/temperatures';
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
        $entityManager->persist(new Dataset()->setAccount($account)->setKeyId(DatasetKey::Distance->value));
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
        $dashboard = $this->Client->request('GET', '/analysis?pluginid=' . $id . '&jahr=2025');
        $this->assertStatusCode(200, $this->Client);
        $monthly = $dashboard->filter('#statistic .summary-month');
        $this->assertCount(12, $monthly->filter('tbody tr'));
        $this->assertCount(0, $dashboard->filter('#statistic .summary-week'));
        $january = $monthly->filter('tbody tr')->last();
        $this->assertSame('January', $january->filter('a')->text());
        $this->assertNull($january->filter('a')->attr('onclick'));
        $this->assertSame('2x', $january->filter('td')->eq(0)->text());
        $this->assertStringContainsString('30,0', $january->filter('td')->eq(1)->text());
        $this->assertStringEndsWith("67\u{00a0}%", $january->filter('td')->eq(2)->text());
        $february = $monthly->filter('tbody tr')->eq(10);
        $this->assertStringContainsString('+50', $february->filter('td')->eq(1)->text());
        parse_str((string) parse_url($january->filter('a')->link()->getUri(), PHP_URL_QUERY), $parameters);
        $this->assertSame((string) strtotime('2025-01-01 UTC'), $parameters['start']);
        $this->assertSame((string) strtotime('2025-01-31 23:59:59 UTC'), $parameters['end']);
        $this->assertSame((string) $running->getId(), $parameters['sport']);

        $display = '/plugin/' . $id;
        $all = $this->Client->xmlHttpRequest('GET', $display . '?jahr=2025&sport=-1');
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('129,0', $all->filter('.summary-month tbody tr')->last()->text());
        $years = $this->Client->xmlHttpRequest('GET', $display . '?jahr=-1&sport=' . $running->getId());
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
        $url = '/plugin/' . $id;
        $overview = $this->Client->xmlHttpRequest('GET', $url);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(6, $overview->filter('.summary-month tbody tr'));
        $this->assertCount(10, $overview->filter('.summary-week tbody tr'));
        $this->assertSame('If you run today: 3 days of running since ' . $today->modify('-2 days')->format('d.m.Y'), $overview->filter('.summary-streak')->text());
        $weeks = $this->Client->xmlHttpRequest('GET', $url . '?jahr=2025&dat=allWeeks');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $weeks->filter('.summary-month, .summary-streak'));
        $this->assertSame('All training weeks 2025', $weeks->filter('.summary-week h2')->text());
        $first = $weeks->filter('.summary-week tbody tr')->last();
        $this->assertSame('Week 1', $first->filter('a')->text());
        $this->assertSame('29.12 - 04.01', $first->filter('th span')->text());
        $this->assertSame('2x', $first->filter('td')->eq(0)->text());

        $config = '/settings/plugins/config?id=' . $id;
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
        $this->assertCount(0, $overview->filter('.summary-streak, .summary-month td small'));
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
        $this->assertSame('publicList', $year->filter('a')->attr('data-target'));
        $this->assertStringContainsString($url, (string) $year->filter('a')->attr('href'));
        $this->assertSame('2x', $year->filter('td')->eq(0)->text());
        $this->assertCount(3, $year->filter('td'));
        $this->assertStringEndsWith("6.21\u{00a0}mi", $year->filter('td')->last()->text());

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
        $url = '/plugin/' . $id;
        $dashboard = $this->Client->request('GET', '/analysis?pluginid=' . $id);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Spring <race>', $dashboard->filter('#pb-table a.training')->text());
        $this->assertSame(
            '/calendar?start=' . strtotime('2025-02-09 UTC') . '&end=' . strtotime('2025-02-15 23:59:59 UTC'),
            $dashboard->filter('#pb-table a[rel="week-link"]')->attr('href')
        );
        $this->assertSame('09.02.2025', $dashboard->filter('#pb-table a[rel="week-link"]')->text());
        $this->assertCount(1, $dashboard->filter('#pb-table .race-weather i.weather-sun'));
        $this->assertSame("sunny at 12\u{A0}°C", $dashboard->filter('#pb-table .race-weather')->text());
        $placements = $dashboard->filter('#pb-table .race-place');
        $this->assertSame(['3.', '', ''], $placements->each(static fn ($cell): string => $cell->text()));
        $this->assertSame('of 100 overall (first 3%)', $placements->filter('span[data-runalyze-tooltip]')->attr('title'));

        $foreignPlugin = $this->findPluginOf($other, 'RunalyzePluginStat_Wettkampf');
        $presenter = self::getContainer()->get(RaceStatisticsPresenter::class);
        $foreignData = $presenter->present($other, $foreignPlugin, new InputBag());
        $this->assertSame([$otherResult], array_keys($foreignData['races']));
        $this->assertSame(strtotime('2025-02-10 UTC'), $foreignData['races'][$otherResult]['weekStart']);
        $this->assertSame(strtotime('2025-02-16 23:59:59 UTC'), $foreignData['races'][$otherResult]['weekEnd']);
        $this->assertCount(0, $dashboard->filter('#all-competitions-table'));
        $all = $this->Client->request('GET', (string) $dashboard->filter('[data-filter=view]')->selectLink('All race results')->attr('href'));
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $all->filter('#pb-table'));
        $this->assertCount(3, $all->filter('#all-competitions-table a.training'));
        $this->assertStringContainsString('4x', $all->filter('.statistics-container')->text());
        $this->assertCount(0, $all->filter('#all-competitions-table[data-runalyze-tablesorter], #all-competitions-table th[data-sorter]'));
        $this->assertStringContainsString('Age grade', $dashboard->filter('#pb-table thead')->text());
        $grade = new Lookup(new FemaleTable(), 40)->getAgeGrade(10.0, 3200);
        $this->assertSame(number_format(100 * $grade->getPerformance(), 2) . ' %', $dashboard->filter('#pb-table .race-grade')->text());
        $this->assertStringContainsString('3.', $dashboard->filter('#pb-table tbody')->text());
        $this->assertSame('53:20', $dashboard->filter('#race-year-comparison td .font-semibold')->text());
        $this->assertSame('2x', $dashboard->filter('#race-year-comparison tr.summary td')->last()->text());
        $points = $this->chartData($dashboard, 'bestzeit10000');
        $this->assertSame([[strtotime('2025-02-09 UTC') * 1000, 3200000.0]], array_first($points));

        $fragment = $this->Client->xmlHttpRequest('GET', $url . '?view=all&sport=' . $cycling->getId());
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Cycling race', $fragment->filter('#all-competitions-table a.training')->text());
        $this->assertStringContainsString("22,5\u{00a0}km/h", $fragment->filter('#all-competitions-table tbody')->text());
        $this->assertStringNotContainsString('Age grade', $fragment->filter('#all-competitions-table thead')->text());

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
            $page = $this->postWithToken($url . '?view=all&sport=' . $running->getId() . '&dat=fun-' . $funId);
            $this->assertStatusCode(200, $this->Client);
            $this->assertSame($url . '?view=all&sport=' . $running->getId(), $this->Client->getRequest()->getRequestUri());
            $this->assertCount(1, $page->filter('#all-competitions-table form[action*="dat=nofun-' . $funId . '"]'));
        }

        $this->assertSame($winterId . ', ' . $funId, $configuration->findValuesForPlugins([$id])[$id]['fun_ids']);
        $points = $this->chartData($this->Client->xmlHttpRequest('GET', $url), 'bestzeit10000');
        $this->assertSame([], array_first($points));

        $this->postWithToken($url . '?dat=nofun-' . $winterId, xhr: true);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame((string) $funId, $configuration->findValuesForPlugins([$id])[$id]['fun_ids']);

        $this->postWithToken('/settings/plugins/config?id=' . $id, [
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
    public function testRaceStatisticsUseSeparateTrackAndRoadStandards(): void
    {
        $entityManager = $this->getEntityManager();
        $account = $this->findExisting(Account::class, $this->idOf($this->Account));
        $account->setGender(Gender::Male)->setBirthyear(2000);
        $running = $this->findSportOf($account, InternalSport::Running);
        $id = $this->idOf($this->findPluginOf($account, 'RunalyzePluginStat_Wettkampf'));
        foreach ([
            [0.1, 12.75, 'Sprint', true],
            [1.61, 400.0, 'Mile', false],
            [3.0, 600.0, 'Track 3000', true],
            [201.0, 90000.0, 'Ultramarathon', false],
        ] as [$km, $seconds, $name, $isTrack]) {
            $activity = new Training()->setAccount($account)->setSport($running)->setTime(strtotime('2025-01-03 UTC'))
                ->setDistance($km)->setS($seconds)->setIsTrack($isTrack);
            $entityManager->persist($activity);
            $entityManager->persist(new Raceresult()->fillFromActivity($activity)->setName($name));
        }

        $entityManager->flush();
        $this->loginClient($this->Client, $account, 'default');
        $page = $this->Client->request('GET', '/plugin/' . $id . '?view=all&sport=' . $running->getId());
        $this->assertStatusCode(200, $this->Client);
        $grades = [];
        foreach ($page->filter('#all-competitions-table tbody tr') as $row) {
            $row = new Crawler($row);
            $grades[$row->filter('a.training')->text()] = $row->filter('.race-grade');
        }
        $this->assertSame(number_format(100 * 9.58 / 12.75, 2) . ' %', $grades['Sprint']->text());
        $trackSource = $grades['Sprint']->attr('title');
        $this->assertIsString($trackSource);
        $this->assertStringContainsString('Runalyze v2.2.0 / WMA', $trackSource);
        $this->assertSame('56.75 %', $grades['Mile']->text());
        $roadSource = $grades['Mile']->attr('title');
        $this->assertIsString($roadSource);
        $this->assertStringContainsString('Alan Jones / USATF (2025)', $roadSource);
        $this->assertSame(number_format(100 * 440.67 / 600.0, 2) . ' %', $grades['Track 3000']->text());
        $this->assertSame('', $grades['Ultramarathon']->text());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testRaceStatisticsSortBothViewsByRawValuesAndPreserveFilters(): void
    {
        $entityManager = $this->getEntityManager();
        $account = $this->findExisting(Account::class, $this->idOf($this->Account));
        $account->setGender(Gender::Female)->setBirthyear(1985);
        $running = $this->findSportOf($account, InternalSport::Running);
        $cycling = $this->findSportOf($account, InternalSport::Cycling);
        $id = $this->idOf($this->findPluginOf($account, 'RunalyzePluginStat_Wettkampf'));
        foreach ([
            [$running, '2025-01-03', 10.0, 3600.0, 'Race 10', 150, 190, 0, 10, 4, 8],
            [$running, '2025-01-04', 10.0, 3200.0, 'Race 2', 150, 180, 20, 2, 1, 2],
            [$running, '2025-01-02', 5.0, 1600.0, 'Track', 170, 185, -5, 1, 2, 1],
            [$running, '2025-01-05', 0.0, 0.0, 'Missing', null, null, null, null, null, null],
            [$cycling, '2025-01-03', 10.0, 1200.0, 'Fast bike', 150, 180, 5, 2, 1, 2],
            [$cycling, '2025-01-02', 10.0, 1800.0, 'Slow bike', 170, 185, 10, 1, 2, 1],
        ] as [$sport, $date, $km, $seconds, $name, $average, $maximum, $temperature, $overall, $ageGroup, $gender]) {
            $activity = new Training()->setAccount($account)->setSport($sport)->setTime(strtotime($date . ' UTC'))
                ->setDistance($km)->setS($seconds)->setIsTrack($name === 'Track')
                ->setPulseAvg($average)->setPulseMax($maximum)->setTemperature($temperature);
            $race = new Raceresult()->fillFromActivity($activity)->setName($name)
                ->setPlaceTotal($overall)->setPlaceAgeclass($ageGroup)->setPlaceGender($gender);
            $entityManager->persist($activity);
            $entityManager->persist($race);
        }

        $entityManager->flush();
        $this->loginClient($this->Client, $account, 'default');
        $url = '/plugin/' . $id . '?view=all&sport=' . $running->getId();
        $orders = [
            'default' => ['Missing', 'Race 2', 'Race 10', 'Track'],
            'date' => ['Track', 'Race 10', 'Race 2', 'Missing'],
            'name' => ['Missing', 'Race 2', 'Race 10', 'Track'],
            'distance' => ['Track', 'Race 2', 'Race 10', 'Missing'],
            'time' => ['Track', 'Race 2', 'Race 10', 'Missing'],
            'pace' => ['Race 2', 'Track', 'Race 10', 'Missing'],
            'heartRate' => ['Race 2', 'Race 10', 'Track', 'Missing'],
            'weather' => ['Track', 'Race 10', 'Race 2', 'Missing'],
            'overall' => ['Track', 'Race 2', 'Race 10', 'Missing'],
            'ageGroup' => ['Race 2', 'Track', 'Race 10', 'Missing'],
            'gender' => ['Track', 'Race 2', 'Race 10', 'Missing'],
        ];

        foreach ($orders as $sort => $expected) {
            $page = $this->Client->request('GET', $url . '&sort=' . $sort . '&ascending=1');
            $this->assertStatusCode(200, $this->Client);
            $this->assertSame($expected, $page->filter('#all-competitions-table a.training')->each(static fn (Crawler $link): string => $link->text()), $sort);
        }

        $page = $this->Client->request('GET', $url . '&sort=distance&ascending=0');
        $this->assertSame(['Race 2', 'Race 10', 'Track', 'Missing'], $page->filter('#all-competitions-table a.training')->each(static fn (Crawler $link): string => $link->text()));
        $this->assertSame('Distance', $page->filter('#all-competitions-table th[aria-sort=descending]')->text());
        $sortForm = $page->filter('form[method=get]')->reduce(static fn (Crawler $form): bool => $form->filter('select[name=sort]')->count() > 0);
        $this->assertSame((string) $running->getId(), $sortForm->filter('input[name=sport]')->attr('value'));
        $this->assertSame('all', $sortForm->filter('input[name=view]')->attr('value'));
        $this->assertStringContainsString('sort=distance', (string) $page->filter('[data-filter=view]')->selectLink('Personal bests')->attr('href'));
        $marker = (string) $page->filter('#all-competitions-table form')->first()->attr('action');
        $this->assertStringContainsString('ascending=0', $marker);
        $page = $this->postWithToken($marker);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString('dat=', $this->Client->getRequest()->getRequestUri());
        $this->assertSame(['Race 2', 'Race 10', 'Track', 'Missing'], $page->filter('#all-competitions-table a.training')->each(static fn (Crawler $link): string => $link->text()));

        $bests = $this->Client->request('GET', (string) $page->filter('[data-filter=view]')->selectLink('Personal bests')->attr('href'));
        $this->assertSame(['Race 2', 'Track'], $bests->filter('#pb-table a.training')->each(static fn (Crawler $link): string => $link->text()));
        $this->assertCount(1, $bests->filter('#race-year-comparison'));
        $this->assertCount(1, $bests->filter('#bestzeit10000[data-runalyze-chart]'));

        $grade = $this->Client->xmlHttpRequest('GET', $url . '&sort=grade&ascending=0');
        $this->assertStatusCode(200, $this->Client);
        $grades = $grade->filter('#all-competitions-table .race-grade')->each(static fn (Crawler $cell): float => (float) $cell->text());
        $sortedGrades = $grades;
        rsort($sortedGrades, SORT_NUMERIC);
        $this->assertSame($sortedGrades, $grades);
        $this->assertSame('Missing', $grade->filter('#all-competitions-table a.training')->last()->text());

        $bike = $this->Client->request('GET', '/plugin/' . $id . '?view=all&sport=' . $cycling->getId() . '&sort=pace&ascending=1');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame(['Slow bike', 'Fast bike'], $bike->filter('#all-competitions-table a.training')->each(static fn (Crawler $link): string => $link->text()));
        $this->assertCount(0, $bike->filter('select[name=sort] option[value=grade]'));
        $this->Client->request('GET', '/plugin/' . $id . '?view=all&sport=' . $cycling->getId() . '&sort=grade');
        $this->assertStatusCode(200, $this->Client);

        foreach (['sort=unknown', 'sort[]=distance', 'ascending=invalid', 'ascending[]=1'] as $invalid) {
            $this->Client->request('GET', $url . '&' . $invalid);
            $this->assertStatusCode(400, $this->Client);
        }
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
        $this->assertSame('55:00', $comparison->filter('td .font-semibold')->text());
        $this->assertSame('1x', $comparison->filter('tr.summary td')->last()->text());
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
        $this->postWithToken('/settings/plugins/install?key=' . $pluginKey);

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

        $this->request('GET', '/settings/plugins/config?id=' . $plugin->getId());

        $this->assertStatusCode(200, $this->Client);

        $this->postWithToken('/settings/plugins/install?key=' . $pluginKey);

        $this->assertStatusCode(404, $this->Client);
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testInstallingAPluginThroughAFragmentReturnsAReloadCommand(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $fragment = $this->postWithToken('/settings/plugins/install?key=RunalyzePluginPanel_TagsSummary', xhr: true);

        $this->assertStatusCode(200, $this->Client);
        $id = $this->idOf($this->findPluginOf($this->Account, 'RunalyzePluginPanel_TagsSummary'));
        $this->assertCount(1, $fragment->filter('a:not(.window):not([data-size])[href="/settings/plugins/config?id=' . $id . '"]'));
        $this->assertCount(1, $fragment->filter('template[data-runalyze-command="reload-content"]'));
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
        $this->postWithToken('/settings/plugins/install?key=RunalyzePluginPanel_Sports');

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

        $this->request('GET', '/settings/plugins/config?id=' . $plugin->getId());

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(
            'This plugin has no configurable options.',
            (string) $this->Client->getResponse()->getContent()
        );

        $this->request('GET', '/plugin/' . $plugin->getId());

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="sports_0"', (string) $this->Client->getResponse()->getContent());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testInstalledSportsPanelShowsOnlyActivitiesOfTheAccount(): void
    {
        $this->createActivitiesOfTwoAccounts();
        $this->getEntityManager()->remove($this->findPluginOf($this->Account, 'RunalyzePluginPanel_Sports'));
        $this->getEntityManager()->flush();

        $token = $this->logInAndGetWriteToken();

        $page = $this->installPlugin('RunalyzePluginPanel_Sports', $token);
        $this->assertCount(0, $page->filter('template[data-runalyze-command="reload-content"]'));
        $this->assertCount(1, $page->filter('main#page form#config_tab_plugins'));

        $plugin = $this->findPluginOf($this->Account, 'RunalyzePluginPanel_Sports');
        $this->assertSame(Plugin::TYPE_PANEL, $plugin->getType());
        $this->assertSame(Plugin::STATE_ACTIVE, $plugin->getActive());

        $page = $this->Client->xmlHttpRequest('GET', '/settings/plugins/config?id=' . $plugin->getId());
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('This plugin has no configurable options.', $page->filter('[role="status"]')->text());

        $page = $this->Client->request('GET', '/plugin/' . $plugin->getId());
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('#sports_0'));
        $this->assertStringContainsString('12.34', $page->filter('#sports_3')->text());
        $this->assertStringNotContainsString('98.76', $page->filter('#sports_3')->text());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testTagsSummaryPanelIsConfiguredAndDeactivated(): void
    {
        $this->createActivitiesOfTwoAccounts();
        $token = $this->logInAndGetWriteToken();

        $page = $this->installPlugin('RunalyzePluginPanel_TagsSummary', $token);

        $plugin = $this->findPluginOf($this->Account, 'RunalyzePluginPanel_TagsSummary');
        $id = $this->idOf($plugin);
        $url = '/settings/plugins/config?id=' . $id;

        $page = $this->Client->xmlHttpRequest('GET', $url);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('select[name="tagssummary_timescale"]'));

        $page = $this->Client->xmlHttpRequest('POST', $url, [
            ...$token,
            'edit' => 'true',
            'tagssummary_timescale' => '6',
        ]);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('6', $page->filter('select[name="tagssummary_timescale"] option[selected]')->attr('value'));
        $this->assertCount(1, $page->filter('template[data-runalyze-command="reload-plugins"][data-runalyze-plugin-id="' . $id . '"]'));
        $configuration = $this->getEntityManager()->getRepository(PluginConf::class)->findForPluginAndKey($id, 'tagssummary_timescale');
        $this->assertInstanceOf(PluginConf::class, $configuration);
        $this->assertSame('6', $configuration->getValue());

        $page = $this->Client->xmlHttpRequest('POST', $url . '&active=0', $token);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Activate plugin', $page->filter('form[action*="active="] button[type=submit]')->text());

        $page = $this->Client->xmlHttpRequest('POST', $url . '&active=1', $token);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Deactivate plugin', $page->filter('form[action*="active="] button[type=submit]')->text());

        $page = $this->Client->xmlHttpRequest('GET', '/plugin/' . $id);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('#tags-summary'));
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testMonthlyStatisticsShowOnlyActivitiesOfTheAccount(): void
    {
        $this->createActivitiesOfTwoAccounts();
        $token = $this->logInAndGetWriteToken();

        $page = $this->installPlugin('RunalyzePluginStat_MonthlyStats', $token);

        $plugin = $this->findPluginOf($this->Account, 'RunalyzePluginStat_MonthlyStats');
        $this->assertSame(Plugin::TYPE_STAT, $plugin->getType());
        $url = '/settings/plugins/config?id=' . $plugin->getId();

        $page = $this->Client->xmlHttpRequest('GET', $url);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('There are no settings.', $page->filter('.panel-surface p')->text());

        $page = $this->Client->xmlHttpRequest('POST', $url . '&active=0', $token);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Activate plugin', $page->filter('form[action*="active="] button[type=submit]')->text());
        $this->assertCount(1, $page->filter('template[data-runalyze-command="reload-content"]'));

        $page = $this->Client->xmlHttpRequest('POST', $url . '&active=2', $token);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Deactivate plugin', $page->filter('form[action*="active="] button[type=submit]')->text());

        $page = $this->Client->xmlHttpRequest('GET', '/plugin/' . $plugin->getId() . '?sport=all&dat=km');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('#monthly-statistics'));
        $this->assertStringContainsString('12,3', $page->filter('#monthly-statistics tbody')->text());
        $this->assertStringNotContainsString('98,8', $page->filter('#monthly-statistics tbody')->text());

        $page = $this->Client->xmlHttpRequest('GET', '/plugin/' . $plugin->getId() . '?sport=all&dat=s');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame(['1:00'], array_values(array_filter($page->filter('#monthly-statistics td')->each(static fn ($cell): string => $cell->text()))));
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testExtremeTrainingTimesAreConfigurable(): void
    {
        $this->createActivitiesOfTwoAccounts();
        $token = $this->logInAndGetWriteToken();

        $plugin = $this->findPluginOf($this->Account, 'RunalyzePluginStat_Trainingszeiten');
        $id = $this->idOf($plugin);
        $url = '/settings/plugins/config?id=' . $id;

        $page = $this->Client->xmlHttpRequest('GET', $url);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('input[name="show_extreme_times"][checked]'));

        $page = $this->Client->xmlHttpRequest('POST', $url, [
            ...$token,
            'edit' => 'true',
        ]);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $page->filter('input[name="show_extreme_times"][checked]'));
        $this->assertCount(1, $page->filter('template[data-runalyze-command="reload-plugins"][data-runalyze-plugin-id="' . $id . '"]'));
        $configuration = $this->getEntityManager()->getRepository(PluginConf::class)->findForPluginAndKey($id, 'show_extreme_times');
        $this->assertInstanceOf(PluginConf::class, $configuration);
        $this->assertSame('0', $configuration->getValue());

        $page = $this->Client->xmlHttpRequest('POST', $url, [
            ...$token,
            'edit' => 'true',
            'show_extreme_times' => '1',
        ]);
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('input[name="show_extreme_times"][checked]'));
        $this->assertSame('1', $this->getEntityManager()->getRepository(PluginConf::class)->findValuesForPlugins([$id])[$id]['show_extreme_times']);

        $page = $this->Client->xmlHttpRequest('GET', '/plugin/' . $id . '?jahr=2025');
        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(2, $page->filter('#daytime[data-runalyze-chart], #weekday[data-runalyze-chart]'));
        $this->assertSame('02:00', $page->filter('#nightly-activities strong')->text());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testStatisticsAndCompetitionsShowOnlyActivitiesOfTheAccount(): void
    {
        $this->createActivitiesOfTwoAccounts();
        $this->logInAndGetWriteToken();

        $plugin = $this->findPluginOf($this->Account, 'RunalyzePluginStat_Statistiken');
        $page = $this->Client->xmlHttpRequest('GET', '/plugin/' . $plugin->getId() . '?jahr=2025');
        $this->assertStatusCode(200, $this->Client);
        $january = $page->filter('.summary-month tbody tr')->last();
        $this->assertSame('January', $january->filter('a')->text());
        $this->assertSame('1x', $january->filter('td')->eq(0)->text());
        $this->assertStringContainsString('12,34', $january->filter('td')->eq(1)->text());
        $this->assertStringEndsWith('50.00', $january->filter('td')->eq(2)->text());

        $plugin = $this->findPluginOf($this->Account, 'RunalyzePluginStat_Wettkampf');
        $page = $this->Client->xmlHttpRequest('GET', '/plugin/' . $plugin->getId() . '?view=all');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Own <race>', $page->filter('#all-competitions-table a.training')->text());
        $this->assertStringNotContainsString('Foreign race', $page->filter('#all-competitions-table')->text());
        $this->assertSame(
            '/calendar?start=' . strtotime('2025-01-05 UTC') . '&end=' . strtotime('2025-01-11 23:59:59 UTC'),
            $page->filter('#all-competitions-table a[rel="week-link"]')->attr('href')
        );
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testCalculationsPanelUpdatesTheMarathonShapeOfTheAccountOnly(): void
    {
        $otherAccount = $this->createActivitiesOfTwoAccounts();
        $plugin = $this->findPluginOf($this->Account, 'RunalyzePluginPanel_Rechenspiele');
        $configuration = $this->getEntityManager()->getRepository(Conf::class);
        $this->assertNull($configuration->findForAccountAndKey($this->Account, 'BASIC_ENDURANCE'));

        $this->logInAndGetWriteToken();

        $page = $this->Client->xmlHttpRequest('GET', '/plugin/' . $plugin->getId());
        $this->assertStatusCode(200, $this->Client);
        $rows = $page->filter('#rechenspiele-values tr');
        $this->assertSame('Effective VO2max', $rows->eq(0)->filter('th')->text());
        $this->assertSame('48.25', $rows->eq(0)->filter('td')->last()->text());
        $this->assertSame('Marathon shape', $rows->eq(1)->filter('th')->text());
        $shape = $configuration->findForAccountAndKey($this->Account, 'BASIC_ENDURANCE');
        $this->assertInstanceOf(Conf::class, $shape);
        $this->assertSame($shape->getValue() . ' %', $rows->eq(1)->filter('td')->last()->text());
        $foreignShape = $configuration->findForAccountAndKey($otherAccount, 'BASIC_ENDURANCE');
        $this->assertInstanceOf(Conf::class, $foreignShape);
        $this->assertSame('83', $foreignShape->getValue());
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testPluginOfAnotherAccountIsNotShown(): void
    {
        $otherAccount = $this->createActivitiesOfTwoAccounts();
        $this->logInAndGetWriteToken();

        $foreignPlugin = $this->findPluginOf($otherAccount, 'RunalyzePluginStat_Trainingszeiten');
        $page = $this->Client->xmlHttpRequest('GET', '/plugin/' . $foreignPlugin->getId());
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('The plugin could not be found.', $page->text());
        $this->assertCount(0, $page->filter('#daytime, #weekday'));
    }

    #[\PHPUnit\Framework\Attributes\Group('plugin')]
    public function testAllActivePanelsOfTheAccountAreShown(): void
    {
        $otherAccount = $this->createActivitiesOfTwoAccounts();
        $token = $this->logInAndGetWriteToken();

        $this->installPlugin('RunalyzePluginPanel_TagsSummary', $token);

        $page = $this->Client->xmlHttpRequest('GET', '/_internal/plugin/all-panels');
        $this->assertStatusCode(200, $this->Client);

        foreach (['Sports', 'Rechenspiele', 'Prognose', 'Equipment', 'Sportler', 'TagsSummary'] as $name) {
            $panel = $this->findPluginOf($this->Account, 'RunalyzePluginPanel_' . $name);
            $this->assertCount(1, $page->filter('#panel-' . $panel->getId() . ' .panel-heading h2'));
            $content = $page->filter('#panel-' . $panel->getId() . ' > .panel-content');
            $this->assertCount(1, $content);
            if (in_array($name, ['Prognose', 'Equipment'], true)) {
                $this->assertNotNull($content->attr('hidden'));
            } else {
                $this->assertNull($content->attr('hidden'));
            }
        }

        $inactive = $this->findPluginOf($this->Account, 'RunalyzePluginPanel_Ziele');
        $this->assertCount(0, $page->filter('#panel-' . $inactive->getId()));

        $foreignPanel = $this->findPluginOf($otherAccount, 'RunalyzePluginPanel_Sports');
        $this->assertCount(0, $page->filter('#panel-' . $foreignPanel->getId()));
        $this->assertStringContainsString('12.34', $page->filter('#sports_3')->text());
        $this->assertStringNotContainsString('98.76', $page->filter('#sports_3')->text());
        $this->assertCount(1, $page->filter('#rechenspiele-values'));
    }

    private function createActivitiesOfTwoAccounts(): Account
    {
        $entityManager = $this->getEntityManager();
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
        $entityManager->persist(new Raceresult()->fillFromActivity($activity)->setOfficialDistance(10.0)->setName('Own <race>'));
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

        return $otherAccount;
    }

    /**
     * @return array{_token: string}
     */
    private function logInAndGetWriteToken(): array
    {
        $this->Client->catchExceptions(false);
        $this->loginClient($this->Client, $this->Account, 'default');

        return [
            '_token' => (string) $this->Client->request('GET', '/settings/account')->filter('meta[name="runalyze-panel-write-token"]')->attr('content'),
        ];
    }

    /**
     * @param array{_token: string} $token
     */
    private function installPlugin(string $key, array $token): Crawler
    {
        $this->Client->request('POST', '/settings/plugins/install?key=' . $key, $token);
        $this->assertStatusCode(303, $this->Client);
        $page = $this->Client->followRedirect();
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('The plugin has been successfully installed.', $page->filter('[role="status"]')->text());

        return $page;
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

        $this->postWithToken('/settings/plugins/install');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testPluginConfigActionRequiresAuthentication(): void
    {
        $this->request('GET', '/settings/plugins/config');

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

        $page = $this->Client->request('GET', '/plugin/' . $plugin->getId());
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame(1, substr_count((string) $this->Client->getResponse()->getContent(), '<!DOCTYPE html>'));
        $this->assertCount(1, $page->filter('#headline'));
        $this->assertCount(1, $page->filter($contentSelector));
        $this->assertSame(
            $plugin->isStatistic() ? ['/plugin/' . $plugin->getId()] : [],
            array_values(array_unique($page->filter('#statistics-nav a[aria-current=page]')->extract(['href'])))
        );

        $fragment = $this->Client->xmlHttpRequest('GET', '/plugin/' . $plugin->getId());
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString('<!DOCTYPE html>', (string) $this->Client->getResponse()->getContent());
        $this->assertCount(0, $fragment->filter('#headline'));
        $this->assertCount(1, $fragment->filter($contentSelector));
        $this->assertCount(0, $fragment->filter('#statistics-nav'));
    }

    public function testPluginConfigActionShowsErrorMessageWhenIdIsMissing(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->request('GET', '/settings/plugins/config');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Something went wrong', (string) $this->Client->getResponse()->getContent());
    }

    public function testPluginConfigActionShowsErrorMessageWhenIdIsNotNumeric(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->request('GET', '/settings/plugins/config?id=not-a-number');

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
        $page = $this->Client->request('GET', '/settings/plugins/config?id=' . $plugin->getId());
        $form = $page->filter('main#page form[action$="active=0"]:not(.ajax)');
        $this->assertCount(1, $form);
        $this->Client->submit($form->form());

        $this->assertStatusCode(303, $this->Client);
        $page = $this->Client->followRedirect();
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('The settings have been saved.', $page->filter('main#page .flash-messages')->text());
        $plugin = $this->getEntityManager()->getRepository(Plugin::class)->find($plugin->getId());
        $this->assertInstanceOf(Plugin::class, $plugin);
        $this->assertSame(Plugin::STATE_INACTIVE, $plugin->getActive());
        $this->assertStringNotContainsString('<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="' . $plugin->getId() . '"></template>', (string) $this->Client->getResponse()->getContent());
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
        $this->postWithToken('/settings/plugins/config?id=' . $plugin->getId() . '&active=99');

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
            '/settings/plugins/config?id=' . $plugin->getId(),
            [
                'edit' => 'true',
                'tagssummary_timescale' => '3',
            ]
        );

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString('<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="' . $plugin->getId() . '"></template>', (string) $this->Client->getResponse()->getContent());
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

        $this->request('GET', '/settings/plugins/config?id=' . $plugin->getId());

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(
            'name="tagssummary_timescale"',
            (string) $this->Client->getResponse()->getContent()
        );

        $this->postWithToken('/settings/plugins/config?id=' . $plugin->getId(), [
            'edit' => 'true',
            'tagssummary_timescale' => '6',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString('<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="' . $plugin->getId() . '"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('<template data-runalyze-command="reload-content"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('Runalyze.reload', (string) $this->Client->getResponse()->getContent());

        $configuration = $this->getEntityManager()
            ->getRepository(PluginConf::class)
            ->findForPluginAndKey($this->idOf($plugin), 'tagssummary_timescale');

        $this->assertInstanceOf(PluginConf::class, $configuration);
        $this->assertSame('6', $configuration->getValue());

        $pluginId = $this->idOf($plugin);
        $this->postWithToken('/settings/plugins/config?id=' . $pluginId . '&active=0');

        $this->assertStatusCode(200, $this->Client);
        $this->getEntityManager()->clear();
        $reloadedPlugin = $this->getEntityManager()->getRepository(Plugin::class)->find($pluginId);
        $this->assertInstanceOf(Plugin::class, $reloadedPlugin);
        $this->assertSame(Plugin::STATE_INACTIVE, $reloadedPlugin->getActive());

        $this->postWithToken('/settings/plugins/config?id=' . $pluginId . '&active=1');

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
        $this->postWithToken('/settings/plugins/install?key=RunalyzePluginPanel_Ziele');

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

        $this->request('GET', '/settings/plugins/config?id=' . $installed->getId());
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

        $this->request('GET', '/settings/plugins/config?id=' . $pluginId);
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString(
            'name="ziel_woche"',
            (string) $this->Client->getResponse()->getContent()
        );

        $this->postWithToken('/settings/plugins/config?id=' . $pluginId, [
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

        $this->request('GET', '/plugin/' . $pluginId);
        $this->assertStatusCode(200, $this->Client);
        $panel = $this->Client->getCrawler()->filter('#panel-' . $pluginId);
        $this->assertCount(1, $panel->filter('[data-runalyze-chart-panel="woche"]'));
        $this->assertCount(0, $panel->filter('[data-runalyze-chart-panel="mon"]'));
        $this->assertStringContainsString('Pace Bunny', $panel->text());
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
        $this->request('GET', '/settings/plugins/config?id=' . $pluginId);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('name="type"', (string) $this->Client->getResponse()->getContent());

        $this->postWithToken('/settings/plugins/config?id=' . $pluginId, [
            'edit' => 'true',
            'type' => (string) $typeId,
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString('<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="' . $pluginId . '"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('<template data-runalyze-command="reload-content"></template>', (string) $this->Client->getResponse()->getContent());
        $this->assertStringNotContainsString('Runalyze.reload', (string) $this->Client->getResponse()->getContent());

        $saved = $this->getEntityManager()->getRepository(PluginConf::class)
            ->findForPluginAndKey($pluginId, 'type');
        $this->assertInstanceOf(PluginConf::class, $saved);
        $this->assertSame((string) $typeId, $saved->getValue());

        $this->postWithToken('/settings/plugins/config?id=' . $pluginId . '&active=0');
        $this->assertStatusCode(200, $this->Client);
        $this->getEntityManager()->clear();
        $reloaded = $this->getEntityManager()->getRepository(Plugin::class)->find($pluginId);
        $this->assertInstanceOf(Plugin::class, $reloaded);
        $this->assertSame(Plugin::STATE_INACTIVE, $reloaded->getActive());

        $this->postWithToken('/settings/plugins/config?id=' . $pluginId . '&active=1');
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
        $this->request('GET', '/settings/plugins/config?id=' . $pluginId);

        $this->assertStatusCode(200, $this->Client);
        $content = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('name="wunschgewicht"', $content);
        $this->assertStringContainsString('name="plot_points"', $content);
        $this->assertStringContainsString('name="plot_timerange"', $content);

        $this->postWithToken('/settings/plugins/config?id=' . $pluginId, [
            'edit' => 'true',
            'wunschgewicht' => '75',
            'plot_points' => '12',
            'plot_timerange' => '30',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString('<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="' . $pluginId . '"></template>', (string) $this->Client->getResponse()->getContent());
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

        $this->postWithToken('/settings/plugins/config?id=' . $pluginId . '&active=0');
        $this->assertStatusCode(200, $this->Client);
        $this->getEntityManager()->clear();
        $inactive = $this->getEntityManager()->getRepository(Plugin::class)->find($pluginId);
        $this->assertInstanceOf(Plugin::class, $inactive);
        $this->assertSame(Plugin::STATE_INACTIVE, $inactive->getActive());

        $this->postWithToken('/settings/plugins/config?id=' . $pluginId . '&active=1');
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
        $this->postWithToken('/settings/plugins/install?key=RunalyzePluginPanel_Rechenspiele');
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('The plugin has been successfully installed.', (string) $this->Client->getResponse()->getContent());

        $plugin = $plugins->findForAccountAndKey($this->Account, 'RunalyzePluginPanel_Rechenspiele');
        $this->assertInstanceOf(Plugin::class, $plugin);
        $this->assertSame(Plugin::TYPE_PANEL, $plugin->getType());
        $id = $this->idOf($plugin);
        $url = '/settings/plugins/config?id=' . $id;
        $settings = [
            'show_trimpvalues' => '1',
            'show_trimpvalues_extra' => '0',
            'show_vo2max' => '1',
            'show_basicendurance' => '0',
        ];

        $form = $this->Client->xmlHttpRequest('GET', $url);
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame(
            ['show_trimpvalues', 'show_vo2max', 'show_basicendurance'],
            $form->filter('input[name^="show_"][checked]')->extract(['name'])
        );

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
        $this->request('GET', '/plugin/rechenspiele/explanation');
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="rechenspiele-calculator"', (string) $this->Client->getResponse()->getContent());

        $this->Client->xmlHttpRequest('GET', '/plugin/rechenspiele/shape?y=lastyear&m=banister');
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
        $crawler = $this->Client->xmlHttpRequest('GET', '/plugin/rechenspiele/shape?y=' . $year . '&m=tsb');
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
        $this->request('GET', '/settings/plugins/config?id=' . $id);

        $this->assertStatusCode(200, $this->Client);
        $content = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('name="distances"', $content);
        $this->assertStringContainsString('name="model"', $content);
        $this->assertStringContainsString('name="use_be"', $content);
        $this->assertStringNotContainsString('VO&lt;sub&gt;2&lt;/sub&gt;max', $content);

        $this->postWithToken('/settings/plugins/config?id=' . $id, [
            'edit' => 'true',
            'distances' => '5, 10, 21.1',
            'model' => 'cpp',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringNotContainsString('<template data-runalyze-command="reload-plugins" data-runalyze-plugin-id="' . $id . '"></template>', (string) $this->Client->getResponse()->getContent());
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

        $this->postWithToken('/settings/plugins/config?id=' . $id . '&active=0');
        $this->assertStatusCode(200, $this->Client);
        $this->getEntityManager()->clear();
        $disabled = $this->getEntityManager()->getRepository(Plugin::class)->find($id);
        $this->assertInstanceOf(Plugin::class, $disabled);
        $this->assertSame(Plugin::STATE_INACTIVE, $disabled->getActive());

        $this->postWithToken('/settings/plugins/config?id=' . $id . '&active=1');
        $this->assertStatusCode(200, $this->Client);
        $this->getEntityManager()->clear();
        $enabled = $this->getEntityManager()->getRepository(Plugin::class)->find($id);
        $this->assertInstanceOf(Plugin::class, $enabled);
        $this->assertSame(Plugin::STATE_ACTIVE, $enabled->getActive());

        $this->request('GET', '/plugin/prognosis/calculator');
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('id="prognosis-calculator"', (string) $this->Client->getResponse()->getContent());

        $this->request('GET', '/plugin/prognosis/trend?distance=10');
        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('formverlauf_10', (string) $this->Client->getResponse()->getContent());
    }

    public function testPluginDisplayActionRequiresAuthentication(): void
    {
        $this->request('GET', '/plugin/999999999');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testPluginDisplayActionShowsNotFoundMessageForAnUnknownPluginId(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->request('GET', '/plugin/999999999');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('could not be found', (string) $this->Client->getResponse()->getContent());
    }
}
