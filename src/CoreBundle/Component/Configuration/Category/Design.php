<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\Select;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsField;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsFieldset;
use Symfony\Component\Finder\Finder;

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
                    new Select(basename((string) $this->Variables['DESIGN_BG_FILE']), $this->getBackgroundOptions()),
                    $this->translator->trans('Background image')
                ),
            ]
        );
    }

    /**
     * @return array<string, string>
     */
    private function getBackgroundOptions(): array
    {
        $files = Finder::create()
            ->files()
            ->in(dirname(__DIR__, 5) . '/public/assets/v2.x/img/backgrounds')
            ->depth(0)
            ->name('/\.(jpe?g|png|gif|svg|tiff|bmp)$/i')
            ->sortByName();

        $options = [];
        foreach ($files as $file) {
            $options[$file->getFilename()] = $file->getFilename();
        }

        return $options;
    }
}
