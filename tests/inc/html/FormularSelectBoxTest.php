<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;

#[Group('default')]
final class FormularSelectBoxTest extends TestCase
{
    /**
     * @var array<string, mixed>
     */
    private array $previousPost;

    protected function setUp(): void
    {
        $this->previousPost = $_POST;
        $_POST = [];
    }

    protected function tearDown(): void
    {
        $_POST = $this->previousPost;
    }

    public function testExplicitSelectionPreservesOptionsAndLayout(): void
    {
        $_POST = [
            'sport' => '1',
        ];

        $field = new FormularSelectBox('sport', 'Sport', '2');
        $field->setOptions([
            1 => 'Running',
            2 => 'Cycling',
        ]);
        $field->setLayout('w50');
        $field->addLayoutClass('block');
        $page = new Crawler($field->getCode());

        $this->assertSame('Sport', $page->filter('div.w50.block label[for="sport"]')->text());
        $this->assertCount(2, $page->filter('select#sport[name="sport"] option'));
        $this->assertSame('2', $page->filter('option[selected]')->attr('value'));
        $this->assertSame('Cycling', $page->filter('option[selected]')->text());
    }

    public function testEmptyExplicitValueDoesNotFallBackToPostedValue(): void
    {
        $_POST = [
            'sport' => '1',
        ];

        $field = new FormularSelectBox('sport', 'Sport', '', readPost: false);
        $field->setOptions([
            '' => 'None',
            1 => 'Running',
        ]);
        $page = new Crawler($field->getCode());

        $this->assertCount(1, $page->filter('option[selected]'));
        $this->assertSame('', $page->filter('option[selected]')->attr('value'));
        $this->assertSame('None', $page->filter('option[selected]')->text());
    }

    public function testNestedPostedValueIsUsedWhenNoExplicitValueIsProvided(): void
    {
        $_POST = [
            'settings' => [
                'sport' => '2',
            ],
        ];

        $field = new FormularSelectBox('settings[sport]', 'Sport');
        $field->setOptions([
            1 => 'Running',
            2 => 'Cycling',
        ]);
        $page = new Crawler($field->getCode());

        $this->assertCount(1, $page->filter('select[name="settings[sport]"] option[selected]'));
        $this->assertSame('2', $page->filter('option[selected]')->attr('value'));
    }

    public function testMultipleSelectionPreservesOptionAttributes(): void
    {
        $field = new FormularSelectBox('sports', 'Sports', ['1', '3']);
        $field->setMultiple();
        $field->addOption(1, 'Running', [
            'data-kind' => 'outdoor',
        ]);
        $field->addOption(2, 'Cycling');
        $field->addOption(3, 'Swimming');
        $page = new Crawler($field->getCode());
        $select = $page->filter('select[name="sports[]"][multiple]');

        $this->assertCount(1, $select);
        $this->assertSame('outdoor', $select->filter('option[value="1"]')->attr('data-kind'));
        $this->assertSame('Running', $select->filter('option[value="1"]')->text());
        $this->assertSame(['1', '3'], $select->filter('option[selected]')->each(
            static fn (Crawler $option): ?string => $option->attr('value')
        ));
        $this->assertCount(0, $select->filter('option[value="2"][selected]'));
    }
}
