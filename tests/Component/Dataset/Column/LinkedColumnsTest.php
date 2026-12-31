<?php

declare(strict_types=1);

namespace App\Tests\Component\Dataset\Column;

use App\Component\Activity\Data\ActivityDetails;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\DatasetKey;
use App\Component\Dataset\DatasetMetadataProvider;
use App\Component\Sport\InternalSport;
use App\Component\Sport\SportDetails;
use App\Services\Activity\SharedActivityUrlGenerator;
use App\Tests\Component\Activity\RendersTemplatesTrait;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[Group('default')]
final class LinkedColumnsTest extends TestCase
{
    use RendersTemplatesTrait;

    private const array ACTIVITY = [
        'id' => 9,
        ActivityDetails::SPORTID => 1,
        ActivityDetails::ELEVATION => 200,
        ActivityDetails::VO2MAX => 45.0,
        ActivityDetails::USE_VO2MAX => 1,
        ActivityDetails::SPLITS => '1.000|5:00-R0.400|2:00',
        'climb_score' => 3.4,
        'percentage_hilly' => 0.5,
    ];

    private const array TOOLS = [
        'activity/9/splits-info',
        'activity/9/elevation-info',
        'activity/9/climb-score',
        'activity/9/time-series-info',
        'activity/9/sub-segments-info',
    ];

    #[DataProvider('columnsWithPageLink')]
    public function testValueOpensAPageOnlyForTheOwner(DatasetKey $key, string $url): void
    {
        $private = $this->cell($key, self::ACTIVITY);
        $shared = $this->cell($key, self::ACTIVITY, isShared: true);

        $this->assertSame([$url], $private->filter('a:not(.window)')->extract(['href']));
        $this->assertCount(0, $shared->filter('a'));
        $this->assertSame($private->filter('a')->html(), $shared->filter('body')->html());
    }

    /**
     * @return iterable<string, array{DatasetKey, string}>
     */
    public static function columnsWithPageLink(): iterable
    {
        yield 'elevation' => [DatasetKey::Elevation, 'activity/9/elevation-info'];
        yield 'climb score' => [DatasetKey::ClimbScore, 'activity/9/climb-score'];
        yield 'percentage hilly' => [DatasetKey::PercentageHilly, 'activity/9/climb-score'];
        yield 'VO2max' => [DatasetKey::VO2maxValue, 'activity/9/vo2max-info'];
        yield 'VO2max icon' => [DatasetKey::VO2maxIcon, 'activity/9/vo2max-info'];
    }

    #[TestWith([1, 0])]
    #[TestWith([0, 1])]
    public function testVO2maxThatIsNotUsedForTheShapeIsLessProminent(int $isUsed, int $expected): void
    {
        $cell = $this->cell(DatasetKey::VO2maxValue, [
            ...self::ACTIVITY,
            ActivityDetails::USE_VO2MAX => $isUsed,
        ]);

        $this->assertCount($expected, $cell->filter('a.unimportant:not(.window)'));
    }

    #[TestWith([DatasetKey::Tools])]
    #[TestWith([DatasetKey::Setting])]
    public function testMenusLinkAllTools(DatasetKey $key): void
    {
        $cell = $this->cell($key, self::ACTIVITY);
        $menu = $cell->filter('details[data-runalyze-menu]:not([open])');
        $this->assertCount(1, $menu);
        $this->assertCount(1, $menu->filter('summary[aria-label]'));
        $this->assertCount(1, $menu->filter('ul[data-runalyze-menu-content].submenu'));
        $this->assertCount(0, $cell->filter('[data-bs-toggle]'));

        $links = $menu->filter('.submenu a:not(.window):not([href$="/edit"])');
        $this->assertSame(self::TOOLS, $links->extract(['href']));
        $this->assertNull($links->first()->attr('data-size'));
    }

    public function testToolsWithoutDataAreNotLinked(): void
    {
        $this->assertSame(
            ['activity/9/time-series-info', 'activity/9/sub-segments-info'],
            $this->cell(DatasetKey::Tools, [
                'id' => 9,
            ])->filter('a:not(.window)')
                ->extract(['href'])
        );
    }

    #[TestWith([1, 'Make private', 'fa-lock', 1])]
    #[TestWith([0, 'Make public', 'fa-unlock', 0])]
    public function testSettingMenuDependsOnThePrivacyOfTheActivity(int $isPublic, string $label, string $icon, int $publicLinks): void
    {
        $menu = $this->cell(DatasetKey::Setting, [
            'id' => 9,
            'is_public' => $isPublic,
        ]);
        $privacy = $menu->filter('[data-action="privacy"][data-activityid="9"]');

        $this->assertSame($label, $privacy->text());
        $this->assertCount(1, $privacy->filter('.' . $icon));
        $this->assertCount(1, $menu->filter('a:not(.window):not([data-size])[href="activity/9/edit"]'));
        $this->assertSame('Do you really want to delete this activity?', $menu->filter('[data-action="delete"][data-activityid="9"]')->attr('data-confirm'));
        $this->assertCount($publicLinks, $menu->filter('a[href="https://example.test/shared/9"][target="_blank"]'));
    }

    #[TestWith([1, 1])]
    #[TestWith([0, 0])]
    public function testSharedLinkIsShownForPublicActivities(int $isPublic, int $expected): void
    {
        $data = [
            'id' => 9,
            'is_public' => $isPublic,
        ];

        $this->assertCount($expected, $this->cell(DatasetKey::SharedLink, $data)->filter('a[href="https://example.test/shared/9"][target="_blank"] > .fa-link'));
        $this->assertCount($expected, $this->example(DatasetKey::SharedLink, $data)->filter('.fa-link'));
    }

    public function testActivityCanBeOpenedInANewTab(): void
    {
        $this->assertCount(1, $this->cell(DatasetKey::OpenTab, [
            'id' => 9,
        ])->filter('a[href="dashboard?id=9#statistics-scrolltag"][target="_blank"]'));
    }

    #[TestWith([DatasetKey::Tools, 5])]
    #[TestWith([DatasetKey::Setting, 9])]
    #[TestWith([DatasetKey::OpenTab, 1])]
    #[TestWith([DatasetKey::SharedLink, 0])]
    public function testExamplesAreNotLinked(DatasetKey $key, int $entries): void
    {
        $example = $this->example($key, [
            ...self::ACTIVITY,
            'is_public' => 1,
        ]);

        $this->assertCount(1, $example->filter('i')->first());
        $this->assertCount(0, $example->filter('a, [data-action]'));
        $this->assertCount($entries, $example->filter('.submenu button, body > span.link'));
    }

    #[TestWith([DatasetKey::Tools])]
    #[TestWith([DatasetKey::Setting])]
    #[TestWith([DatasetKey::OpenTab])]
    #[TestWith([DatasetKey::SharedLink])]
    public function testSummaryRowsHaveNoActivityToLink(DatasetKey $key): void
    {
        $this->assertSame('', $key->column(new FakeTranslator())->contentFor($this->context([
            ActivityDetails::DISTANCE => 10.0,
        ])));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function cell(DatasetKey $key, array $data, bool $isShared = false): Crawler
    {
        return new Crawler('<body>' . $this->renderCell($key->column(new FakeTranslator())->contentFor($this->context($data, $isShared))) . '</body>');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function example(DatasetKey $key, array $data): Crawler
    {
        return new Crawler('<body>' . $this->renderCell($key->column(new FakeTranslator())->exampleFor($this->context($data))) . '</body>');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function context(array $data, bool $isShared = false): DatasetContext
    {
        $routes = new RouteCollection();
        $routes->add('shared-activity', new Route('/shared/{activityHash}'));
        $translator = new FakeTranslator();
        $metadata = $this->createStub(DatasetMetadataProvider::class);
        $metadata->method('sport')->willReturn(new SportDetails(id: 1, internalSport: InternalSport::Running));

        return new DatasetContext(
            $data,
            $translator,
            $metadata,
            sharedActivityUrls: new SharedActivityUrlGenerator(new UrlGenerator($routes, new RequestContext('', 'GET', 'example.test', 'https'))),
            isShared: $isShared,
            configuration: new RunalyzeConfigurationList($translator)
        );
    }
}
