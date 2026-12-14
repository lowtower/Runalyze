<?php

declare(strict_types=1);

use Runalyze\Bundle\CoreBundle\Services\Configuration\SettingsTabsRenderer;
use Runalyze\Bundle\CoreBundle\Services\LegacyPluginOutputRenderer;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @deprecated Use SettingsTabsRenderer for settings rendering.
 */
class ConfigTabs
{
    public static string $CONFIG_URL = 'settings';

    public static string $TABS_ID = 'config-tabs';

    /**
     * @var list<string>
     */
    private static array $Messages = [];

    /**
     * @var array<string, ConfigTab>
     */
    private array $Tabs = [];

    private string $defaultKey = '';

    private readonly SettingsTabsRenderer $renderer;

    public function __construct(?TranslatorInterface $translator = null)
    {
        $this->renderer = new SettingsTabsRenderer($translator ?? TranslatorRegistry::translator(), new LegacyPluginOutputRenderer());
    }

    public static function addMessage(string $HTMLcode): void
    {
        self::$Messages[] = $HTMLcode;
    }

    /**
     * @param Closure(): string $callback
     */
    public static function withMessageScope(Closure $callback): string
    {
        $previousMessages = self::$Messages;
        self::$Messages = [];

        try {
            return $callback();
        } finally {
            self::$Messages = $previousMessages;
        }
    }

    /**
     * @return list<string>
     */
    public static function messages(): array
    {
        return self::$Messages;
    }

    public function addDefaultTab(ConfigTab $Tab): void
    {
        $this->defaultKey = $Tab->getKey();
        $this->addTab($Tab);
    }

    public function addTab(ConfigTab $Tab): void
    {
        $this->Tabs[$Tab->getKey()] = $Tab;
    }

    public function display(string $key, bool $submitted, bool $showContainer): void
    {
        $tab = $this->Tabs[$key === '' ? $this->defaultKey : $key] ?? null;

        $save = $submitted && $tab instanceof ConfigTab
            ? static fn (): int => $tab->parsePostData($_POST)
            : null;

        echo self::withMessageScope(fn (): string => $this->renderer->render($tab, $showContainer, $save, self::messages(...), self::$TABS_ID));
    }
}
