<?php

/**
 * This file contains class::Design
 * @package Runalyze\Configuration\Category
 */

namespace Runalyze\Configuration\Category;

use Runalyze\Configuration\Fieldset;
use Runalyze\Parameter\SelectFile;

/**
 * Configuration category: Design
 * @author Hannes Christiansen
 * @package Runalyze\Configuration\Category
 */
class Design extends \Runalyze\Configuration\Category
{
    /**
     * Internal key
     */
    protected function key(): string
    {
        return 'design';
    }

    protected function createHandles()
    {
        $this->createHandle('DESIGN_BG_FILE', new SelectFile('public/assets/v2.x/img/backgrounds/runalyze.jpg', [
            'folder' => 'public/assets/v2.x/img/backgrounds/',
            'extensions' => ['jpg', 'png', 'gif', 'jpeg', 'svg', 'tiff', 'bmp'],
        ]));
    }

    /**
     * @return string path without leading 'public/'
     */
    public function backgroundImage(): string
    {
        return 'assets/v2.x/img/backgrounds/' . basename($this->get('DESIGN_BG_FILE'));
    }

    /**
     * @return array<string, string>
     */
    public function backgroundOptions(): array
    {
        /** @var SelectFile $parameter */
        $parameter = $this->object('DESIGN_BG_FILE');

        return $parameter->options();
    }

    protected function registerOnchangeEvents()
    {
        $this->handle('DESIGN_BG_FILE')
            ->registerOnchangeEvent(self::class . '::setBackgroundImageToBody');
    }

    public function Fieldset(bool $legacy = true): \Runalyze\Configuration\Fieldset
    {
        $Fieldset = new Fieldset($this->translator->trans('Design'), $legacy, $this->translator);
        $Fieldset->addHandle($this->handle('DESIGN_BG_FILE'), [
            'label' => $this->translator->trans('Background image'),
        ]);

        return $Fieldset;
    }

    public static function setBackgroundImageToBody(): void
    {
        $url = \Runalyze\Configuration::Design()->backgroundImage();

        echo '<template data-runalyze-command="set-background-image" data-runalyze-background="' . htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></template>';
    }
}
