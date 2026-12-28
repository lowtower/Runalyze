<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

final class ImageAlternativeTextTest extends TestCase
{
    public function testAllImagesInTemplatesHaveAnAlternativeText(): void
    {
        $imagesWithoutText = [];
        $templates = new Finder()
            ->files()
            ->in([__DIR__ . '/../../templates', __DIR__ . '/../../plugins'])
            ->name('*.twig')
            ->contains('<img');

        foreach ($templates as $template) {
            if (preg_match('/<img(?![^>]*\salt=)/', $template->getContents()) === 1) {
                $imagesWithoutText[] = $template->getRelativePathname();
            }
        }

        $this->assertGreaterThan(0, $templates->count());
        $this->assertSame([], $imagesWithoutText);
    }
}
