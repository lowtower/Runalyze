<?php

declare(strict_types=1);

namespace Runalyze\Parameter;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class SelectFileTest extends \PHPUnit\Framework\TestCase
{
    protected \Runalyze\Parameter\SelectFile $object;

    protected function setUp(): void
    {
        $this->object = new SelectFile('path/to/file.jpg', [
            'folder' => 'dir/',
            'extensions' => ['jpg', 'png', 'gif'],
            'filename_only' => false,
        ]);
    }

    public function testSet(): void
    {
        $this->assertEquals('path/to/file.jpg', $this->object->value());

        $this->object->set('another/path/to/file.png');
        $this->assertEquals('another/path/to/file.png', $this->object->value());
    }

    public function testWrongExtension(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->object->set('path/to/file.php');
    }

    public function testWrongPath(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->object->set('../private/file.jpg');
    }

    public function testRootPath(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->object->set('/usr/file.jpg');
    }

    public function testNoExtension(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->object->set('/bin/shell');
    }

    public function testUppercaseVariantsAllowed(): void
    {
        $this->object->set('another/path/to/file.PNG');
        $this->assertEquals('another/path/to/file.PNG', $this->object->value());
    }

    public function testUppercaseVariantsDisallowed(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->object->allowUppercaseVariants(false);
        $this->object->set('another/path/to/file.PNG');
    }

    public function testOptionsResolveProjectRelativeFoldersWithoutFrontendPath(): void
    {
        $folder = 'public/assets/v2.x/img/backgrounds/';
        $select = new SelectFile('runalyze.jpg', [
            'folder' => $folder,
            'extensions' => ['jpg'],
        ]);

        $this->assertFalse(defined('FRONTEND_PATH'));
        $this->assertSame('runalyze.jpg', $select->options()['runalyze.jpg']);
        $this->assertArrayNotHasKey('leer.png', $select->options());

        $select = new SelectFile($folder . 'runalyze.jpg', [
            'folder' => [$folder],
            'extensions' => ['jpg'],
            'filename_only' => false,
        ]);

        $this->assertSame('runalyze.jpg', $select->options()[$folder . 'runalyze.jpg']);
        $this->assertArrayNotHasKey($folder . 'leer.png', $select->options());
    }

    public function testFilenameOnly(): void
    {
        $select = new SelectFile('file.jpg', [
            'folder' => 'dir/',
            'extensions' => ['jpg', 'png', 'gif'],
            'filename_only' => true,
        ]);

        $this->assertEquals('file.jpg', $select->value());
    }
}
