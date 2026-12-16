<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration;

use Runalyze\Configuration\Handle;

final class SettingsFieldset
{
    private string $id = '';

    private bool $collapsed = false;

    /**
     * @var list<array{handle: Handle, options: array<string, mixed>, rowOptions: array<int, string>|null}>
     */
    private array $definitions = [];

    public function __construct(
        private readonly string $title
    ) {}

    public function getId(): string
    {
        return $this->id;
    }

    public function setId(string $id): void
    {
        $this->id = $id;
    }

    public function setCollapsed(): void
    {
        $this->collapsed = true;
    }

    /**
     * @param array<string, mixed> $options
     * @param array<int, string>|null $rowOptions
     */
    public function addHandle(Handle $handle, array $options = [], ?array $rowOptions = null): void
    {
        $this->definitions[] = [
            'handle' => $handle,
            'options' => $options,
            'rowOptions' => $rowOptions,
        ];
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
            'id' => $this->id,
            'title' => $this->title,
            'collapsed' => $this->collapsed,
            'fields' => $fields,
        ];
    }
}
