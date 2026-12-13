<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Configuration;

use Closure;
use ConfigTab;
use Runalyze\Bundle\CoreBundle\Services\LegacyPluginOutputRenderer;
use Runalyze\Bundle\CoreBundle\Services\ReloadCommand;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

final readonly class SettingsTabsRenderer
{
    public function __construct(
        private TranslatorInterface $translator,
        private LegacyPluginOutputRenderer $legacyOutputRenderer
    ) {}

    /**
     * @param array<string, mixed> $postData
     * @param Closure(): list<string> $messages
     *
     * @throws Throwable
     */
    public function render(?ConfigTab $tab, bool $submitted, bool $showContainer, array $postData, Closure $messages, string $containerId = 'config-tabs', ?int $reloadFlag = null): string
    {
        return (string) $this->legacyOutputRenderer->render(function () use ($tab, $submitted, $showContainer, $postData, $messages, $containerId, $reloadFlag): void {
            if ($submitted && $tab instanceof ConfigTab) {
                $flag = $reloadFlag ?? $tab->parsePostData($postData);

                echo '<div class="panel-heading" id="submit-info"><p class="okay"><em>'
                    . $this->translator->trans('The settings have been saved.') . '</em></p>'
                    . implode('', $messages()) . '</div>';
                echo ReloadCommand::render($flag);
            }

            if ($showContainer) {
                echo '<div id="' . htmlspecialchars($containerId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';
            }

            $tab?->display();

            if ($showContainer) {
                echo '</div>';
            }
        })->getContent();
    }
}
