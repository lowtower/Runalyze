<?php

use Runalyze\Bundle\CoreBundle\Services\ReloadCommand;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * This file contains class::ConfigTabs
 * @package Runalyze\System\Config
 */
/**
 * @author Hannes Christiansen
 * @package Runalyze\System\Config
 */
class ConfigTabs
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

    /**
     * URL for config-window
     * @var string
     */
    public static $CONFIG_URL = 'settings';

    /**
     * HTML-ID for div
     * @var string
     */
    public static $TABS_ID = 'config-tabs';

    /**
     * Messages to show after submit
     * @var array
     */
    private static $Messages = [];

    /**
     * @var array<string, ConfigTab>
     */
    private array $Tabs = [];

    private string $defaultKey = '';

    /**
     * Add message after submit
     * @param string $HTMLcode HTML::info() or HTML::text() or HTML::warning() or HTML::error()
     */
    public static function addMessage($HTMLcode): void
    {
        self::$Messages[] = $HTMLcode;
    }

    /**
     * Add a tab and set it as the default one
     */
    public function addDefaultTab(ConfigTab $Tab): void
    {
        $this->defaultKey = $Tab->getKey();
        $this->addTab($Tab);
    }

    public function addTab(ConfigTab $Tab): void
    {
        $this->Tabs[$Tab->getKey()] = $Tab;
    }

    /**
     * Display tabs
     */
    public function display(string $key, bool $submitted, bool $showContainer): void
    {
        $tab = $this->Tabs[$key === '' ? $this->defaultKey : $key] ?? null;

        if ($submitted && $tab !== null) {
            $flag = $tab->parsePostData();

            $SubmitInfo = '<p class="okay"><em>' . $this->translator->trans('The settings have been saved.') . '</em></p>';

            if (! empty(self::$Messages)) {
                $SubmitInfo .= implode('', self::$Messages);
            }

            echo '<div class="panel-heading" id="submit-info">' . $SubmitInfo . '</div>';
            echo ReloadCommand::render($flag);
        }

        if ($showContainer) {
            echo '<div id="' . self::$TABS_ID . '">';
        }

        $tab?->display();

        if ($showContainer) {
            echo '</div>';
        }
    }
}
