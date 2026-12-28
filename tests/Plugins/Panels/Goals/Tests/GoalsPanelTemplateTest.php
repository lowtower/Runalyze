<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Goals\Tests;

use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Twig\Environment;

#[Group('plugin')]
#[Group('requiresKernel')]
final class GoalsPanelTemplateTest extends KernelTestCase
{
    public function testOnlyTheSelectedRangeIsVisible(): void
    {
        $page = $this->render('@Goals/panel.html.twig', [
            'plugin_id' => 5,
            'panel_data' => [
                'ranges' => [
                    [
                        'key' => 'woche',
                        'name' => 'Week',
                        'start' => '16.11.2026',
                        'end' => '22.11.2026',
                        'duration_days' => 7,
                        'rows' => [
                            [
                                'name' => 'Current',
                                'type' => 'line',
                                'lvl' => 1,
                                'sep' => false,
                                'km' => 10.0,
                                'anz' => 2.0,
                            ],
                            [
                                'name' => 'Me',
                                'type' => 'bar',
                                'val' => 50.0,
                                'max' => 100.0,
                                'color' => 'success',
                            ],
                            [
                                'name' => 'Pace&nbsp;Bunny',
                                'type' => 'bar',
                                'val' => 30.0,
                                'max' => 100.0,
                                'color' => 'info',
                            ],
                        ],
                    ],
                    [
                        'key' => 'mon',
                        'name' => 'Month',
                        'start' => '01.11.2026',
                        'end' => '30.11.2026',
                        'duration_days' => 30,
                        'rows' => [],
                    ],
                ],
            ],
        ]);

        $this->assertSame(['woche', 'mon'], $page->filter('[data-runalyze-chart-tab]')->extract(['data-runalyze-chart-tab']));
        $this->assertSame('Week', $page->filter('[aria-pressed="true"]')->text());
        $this->assertCount(1, $page->filter('[data-runalyze-chart-panel="mon"][hidden]'));
        $week = $page->filter('[data-runalyze-chart-panel="woche"]:not([hidden])');
        $this->assertSame('Current', $week->filter('dt')->text());
        $this->assertStringContainsString("(2x) 10.0\u{A0}km", $week->filter('dd')->text());
        $this->assertSame(['Me 50 %', 'Pace Bunny 30 %'], $week->filter('label')->each(static fn (Crawler $label): string => $label->text()));
        $this->assertSame(['50', '30'], $week->filter('progress')->extract(['value']));
        $this->assertStringContainsString('16.11.2026 to 22.11.2026 (7 days)', $week->text());
    }

    public function testRendersAnEmptyPanelWithoutRangeNavigation(): void
    {
        $page = $this->render('@Goals/panel.html.twig', [
            'plugin_id' => 5,
            'panel_data' => [
                'ranges' => [],
            ],
        ]);

        $this->assertSame('Goals', $page->filter('h2')->text());
        $this->assertCount(0, $page->filter('[data-runalyze-chart-tab]'));
    }

    public function testConfigurationFormPreservesLegacySettingNames(): void
    {
        $page = $this->render('@Goals/configuration.html.twig', [
            'plugin_id' => 5,
            'inactive' => false,
            'reload_command' => '',
            'config_data' => [
                'ranges' => [
                    [
                        'key' => 'woche',
                        'name' => 'Week',
                        'start' => '16.11.2026',
                        'end' => '22.11.2026',
                        'note' => null,
                        'show' => true,
                        'goal' => 120,
                    ],
                    [
                        'key' => 'mon',
                        'name' => 'Month',
                        'start' => '01.11.2026',
                        'end' => '30.11.2026',
                        'note' => null,
                        'show' => false,
                        'goal' => 0,
                    ],
                ],
                'show_details' => false,
            ],
        ]);

        $this->assertNotNull($page->filter('[name="ziel_show_woche"]')->attr('checked'));
        $this->assertSame('120', $page->filter('[name="ziel_woche"][min="0"][step="1"]')->attr('value'));
        $this->assertNull($page->filter('[name="ziel_show_mon"]')->attr('checked'));
        $this->assertNull($page->filter('[name="details"]')->attr('checked'));
        $this->assertSame('true', $page->filter('[name="edit"]')->attr('value'));
        $this->assertNotEmpty($page->filter('[name="_token"]')->attr('value'));
        $this->assertStringContainsString('Deactivate plugin', $page->text());
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context): Crawler
    {
        $container = self::getContainer();
        $request = Request::create('/');
        $request->setSession(new Session(new MockArraySessionStorage()));
        $container->get(RequestStack::class)->push($request);

        return new Crawler($container->get(Environment::class)->render($template, $context));
    }
}
