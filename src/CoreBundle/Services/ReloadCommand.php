<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services;

final class ReloadCommand
{
    public static function render(int $flag, ?int $pluginId = null): string
    {
        $command = match ($flag) {
            ReloadFlag::DATA_BROWSER => 'reload-data-browser',
            ReloadFlag::TRAINING => 'reload-training',
            ReloadFlag::TRAINING_AND_DATA_BROWSER => 'reload-data-browser-and-training',
            ReloadFlag::PLUGINS => 'reload-plugins',
            ReloadFlag::ALL => 'reload-content',
            ReloadFlag::PAGE => 'reload-page',
            default => '',
        };

        if ($command === '') {
            return '';
        }

        $pluginAttribute = $flag === ReloadFlag::PLUGINS && $pluginId !== null
            ? ' data-runalyze-plugin-id="' . $pluginId . '"'
            : '';

        return '<template data-runalyze-command="' . $command . '"' . $pluginAttribute . '></template>';
    }
}
