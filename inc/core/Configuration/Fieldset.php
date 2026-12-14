<?php

/**
 * This file contains class::Fieldset
 * @package Runalyze\Configuration
 */

namespace Runalyze\Configuration;

use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsFieldView;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Configuration fieldset
 * @author Hannes Christiansen
 * @package Runalyze\Configuration
 */
class Fieldset extends \FormularFieldset
{
    protected ?FieldFactory $Factory;

    /**
     * @var list<array{handle: Handle, options: array<string, mixed>, rowOptions: array<int, string>|null}>
     */
    private array $definitions = [];

    public function __construct(string $title, bool $legacy = true, ?TranslatorInterface $translator = null)
    {
        parent::__construct($title, $translator);

        $this->Factory = $legacy ? new FieldFactory() : null;
    }

    /**
     * @return array{id: string, title: string, collapsed: bool, fields: list<SettingsFieldView>}
     */
    public function templateData(): array
    {
        $fields = [];
        foreach ($this->definitions as $definition) {
            $fields[] = SettingsFieldView::fromHandle($definition['handle'], $definition['options'], $definition['rowOptions']);
        }

        return [
            'id' => $this->getId(),
            'title' => $this->title,
            'collapsed' => $this->collapsed,
            'fields' => $fields,
        ];
    }

    /**
     * @param array<string, mixed> $options
     * @param array<int, string>|null $rowOptions
     */
    public function addHandle(Handle $Handle, array $options = [], ?array $rowOptions = null): void
    {
        $this->definitions[] = [
            'handle' => $Handle,
            'options' => $options,
            'rowOptions' => $rowOptions,
        ];
        if ($this->Factory instanceof FieldFactory) {
            $this->addField($this->Factory->FieldFor($Handle, $options, $rowOptions));
        }
    }
}
