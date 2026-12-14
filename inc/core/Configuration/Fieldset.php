<?php

/**
 * This file contains class::Fieldset
 * @package Runalyze\Configuration
 */

namespace Runalyze\Configuration;

/**
 * Configuration fieldset
 * @author Hannes Christiansen
 * @package Runalyze\Configuration
 */
class Fieldset extends \FormularFieldset
{
    protected FieldFactory $Factory;

    public function __construct(string $title)
    {
        parent::__construct($title);

        $this->Factory = new FieldFactory();
    }

    /**
     * @return array{id: string, title: string, collapsed: bool, fields: list<string>}
     */
    public function templateData(): array
    {
        $fields = [];
        foreach ($this->fields as $field) {
            $fields[] = $field->getCode();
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
        $this->addField($this->Factory->FieldFor($Handle, $options, $rowOptions));
    }
}
