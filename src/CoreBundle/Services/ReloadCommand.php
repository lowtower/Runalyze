<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services;

final class ReloadCommand
{
    public static function render(int $flag, ?int $pluginId = null): string
    {
        $command = match ($flag) {
            AutomaticReloadFlagSetter::FLAG_DATA_BROWSER => 'reload-data-browser',
            AutomaticReloadFlagSetter::FLAG_TRAINING => 'reload-training',
            AutomaticReloadFlagSetter::FLAG_TRAINING_AND_DATA_BROWSER => 'reload-data-browser-and-training',
            AutomaticReloadFlagSetter::FLAG_PLUGINS => 'reload-plugins',
            AutomaticReloadFlagSetter::FLAG_ALL => 'reload-content',
            AutomaticReloadFlagSetter::FLAG_PAGE => 'reload-page',
            default => '',
        };

        if ($command === '') {
            return '';
        }

        $pluginAttribute = $flag === AutomaticReloadFlagSetter::FLAG_PLUGINS && $pluginId !== null
            ? ' data-runalyze-plugin-id="' . $pluginId . '"'
            : '';

        return '<template data-runalyze-command="' . $command . '"' . $pluginAttribute . '></template>';
    }
}
