<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\UX\TwigComponent\Test\InteractsWithTwigComponents;
use Twig\Error\RuntimeError;

#[Group('requiresKernel')]
final class UiComponentsTest extends KernelTestCase
{
    use InteractsWithTwigComponents;

    public function testButtonDoesNotSubmitAFormByDefault(): void
    {
        $button = $this->renderTwigComponent('Button', content: 'Save')->crawler()->filter('button');

        $this->assertSame('Save', $button->text());
        $this->assertSame('button', $button->attr('type'));
    }

    public function testButtonWithAnAddressIsALink(): void
    {
        $link = $this->renderTwigComponent('Button', [
            'href' => '/upload',
        ], 'Upload')->crawler()->filter('a');

        $this->assertSame('/upload', $link->attr('href'));
        $this->assertNull($link->attr('type'));
    }

    public function testButtonRejectsAnUnknownVariant(): void
    {
        $this->expectException(RuntimeError::class);

        $this->renderTwigComponent('Button', [
            'variant' => 'unknown',
        ]);
    }

    public function testCardShowsTitleActionsAndContent(): void
    {
        $card = $this->renderTwigComponent('Card', [
            'title' => 'Goals & plans',
            'level' => 3,
        ], '<p>Text</p>', [
            'actions' => '<a href="/add">Add</a>',
        ])->crawler();

        $this->assertSame('Goals & plans', $card->filter('h3')->text());
        $this->assertSame('/add', $card->filter('header a')->attr('href'));
        $this->assertSame('Text', $card->filter('section > div > p')->text());
    }

    public function testCardWithoutTitleHasNoHeader(): void
    {
        $this->assertCount(0, $this->renderTwigComponent('Card')->crawler()->filter('header'));
    }

    public function testMetricShowsZero(): void
    {
        $metric = $this->renderTwigComponent('Metric', [
            'label' => 'Distance',
            'value' => 0,
            'unit' => 'km',
        ])->crawler();

        $this->assertSame('Distance', $metric->filter('dt')->text());
        $this->assertSame('0 km', $metric->filter('dd')->text());
    }

    public function testProgressDoesNotExceedItsMaximum(): void
    {
        $progress = $this->renderTwigComponent('Progress', [
            'label' => 'Activities',
            'value' => 14,
            'max' => 12,
        ])
            ->crawler()->filter('label > progress');

        $this->assertSame('12', $progress->attr('value'));
        $this->assertSame('12', $progress->attr('max'));
    }

    public function testProgressWithoutValueIsIndeterminate(): void
    {
        $progress = $this->renderTwigComponent('Progress:Bar', [
            'aria-label' => 'Loading',
        ])->crawler()->filter('progress');

        $this->assertNull($progress->attr('value'));
        $this->assertSame('Loading', $progress->attr('aria-label'));
        $this->assertStringContainsString('d-progress-primary', (string) $progress->attr('class'));
    }

    public function testTableCanBeScrolledWithTheKeyboard(): void
    {
        $table = $this->renderTwigComponent('Table', [
            'caption' => 'Activities',
        ])->crawler();

        $this->assertSame('0', $table->filter('[role="region"][aria-label="Activities"]')->attr('tabindex'));
        $this->assertSame('Activities', $table->filter('caption')->text());
    }

    public function testTablePagerIsHiddenUntilEnhanced(): void
    {
        $pager = $this->renderTwigComponent('TablePager', [
            'target' => '#activities',
        ])->crawler()->filter('[data-runalyze-tablesorter-target]');

        $this->assertSame('#activities', $pager->attr('data-runalyze-tablesorter-target'));
        $this->assertCount(1, $pager->filter('[hidden]'));
    }

    public function testOnlyTheActiveTabIsTheCurrentPage(): void
    {
        $this->assertSame('page', $this->renderTwigComponent('Tabs:Item', [
            'active' => true,
        ])->crawler()->filter('a')->attr('aria-current'));
        $this->assertNull($this->renderTwigComponent('Tabs:Item')->crawler()->filter('a')->attr('aria-current'));
    }

    #[TestWith(['info', 'status'])]
    #[TestWith(['success', 'status'])]
    #[TestWith(['warning', 'status'])]
    #[TestWith(['error', 'alert'])]
    public function testOnlyErrorsInterruptScreenReaders(string $type, string $role): void
    {
        $alert = $this->renderTwigComponent('Alert', [
            'type' => $type,
        ], 'Message')->crawler();

        $this->assertSame('Message', $alert->filter(sprintf('[role="%s"]', $role))->text());
    }
}
