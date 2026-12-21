<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset;

use Symfony\Contracts\Translation\TranslatorInterface;

abstract class AbstractDatasetColumn
{
    public function __construct(
        protected readonly TranslatorInterface $translator
    ) {}

    abstract public function id(): int;

    abstract public function label(): string;

    abstract public function stringFor(DatasetContext $context): string;

    public function stringForExample(DatasetContext $context): string
    {
        return $this->stringFor($context);
    }

    public function shortLabel(): string
    {
        return $this->label();
    }

    public function description(): string
    {
        return '';
    }

    public function cssClass(): string
    {
        return '';
    }

    public function defaultCssStyle(): string
    {
        return '';
    }

    /**
     * @return array{class: ?string, style: string}|null
     */
    public function valueDependendCssStyle(DatasetContext $context): ?array
    {
        return null;
    }
}
