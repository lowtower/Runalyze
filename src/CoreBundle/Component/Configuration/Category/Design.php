<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsField;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsFieldset;
use Runalyze\Parameter\SelectFile;

class Design extends AbstractFormCategory
{
    /**
     * @return array<string, string>
     */
    public function getDefaultVariables(): array
    {
        return [
            'DESIGN_BG_FILE' => 'runalyze.jpg',
        ];
    }

    public function getBackgroundImage(): string
    {
        return self::backgroundImagePath((string) $this->Variables['DESIGN_BG_FILE']);
    }

    public static function backgroundImagePath(string $file): string
    {
        return 'assets/v2.x/img/backgrounds/' . basename($file);
    }

    public function createSettingsFieldset(): SettingsFieldset
    {
        return new SettingsFieldset(
            'design',
            $this->translator->trans('Design'),
            [
                new SettingsField(
                    'DESIGN_BG_FILE',
                    $this->getBackgroundFile(),
                    $this->translator->trans('Background image')
                ),
            ]
        );
    }

    private function getBackgroundFile(): SelectFile
    {
        $file = new SelectFile($this->getDefaultVariables()['DESIGN_BG_FILE'], [
            'folder' => 'public/assets/v2.x/img/backgrounds/',
            'extensions' => ['jpg', 'png', 'gif', 'jpeg', 'svg', 'tiff', 'bmp'],
        ]);

        try {
            $file->set((string) $this->Variables['DESIGN_BG_FILE']);
        } catch (InvalidArgumentException) {
            // A stored file of an unknown type is replaced by the default image.
        }

        return $file;
    }
}
