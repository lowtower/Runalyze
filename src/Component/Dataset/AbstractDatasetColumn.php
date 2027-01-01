<?php

declare(strict_types=1);

namespace App\Component\Dataset;

use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Markup;

abstract class AbstractDatasetColumn
{
    public function __construct(
        protected readonly TranslatorInterface $translator
    ) {}

    abstract public function label(): string;

    /**
     * @return string|Markup|CellTemplate a string is escaped, trusted HTML has to be passed as Markup
     */
    abstract public function contentFor(DatasetContext $context): string|Markup|CellTemplate;

    /**
     * @return list<string> fields of the activity table that the column needs
     */
    public function fields(): array
    {
        return [];
    }

    /**
     * The alias identifies the join, so that columns can share it.
     *
     * @return array{alias: string, join: string, field: string}|null
     */
    public function joinDefinition(string $tablePrefix): ?array
    {
        return null;
    }

    public function isPublicByDefault(): bool
    {
        return true;
    }

    public function hasPrivacyOption(): bool
    {
        return true;
    }

    /**
     * @return SummaryMode|null null if the values can't be summarized
     */
    public function summaryMode(): ?SummaryMode
    {
        return null;
    }

    /**
     * @return array<string, string> SQL expressions by field name
     */
    final public function summaryQueries(bool $elevationCorrection): array
    {
        $mode = $this->summaryMode();
        if (! $mode instanceof SummaryMode) {
            return [];
        }

        $fields = $mode === SummaryMode::VO2max
            ? [$elevationCorrection ? 'vo2max_with_elevation' : 'vo2max']
            : $this->fields();
        $queries = [];
        foreach ($fields as $field) {
            $queries[$field] = $mode->query($field, $elevationCorrection);
        }

        return $queries;
    }

    public function exampleFor(DatasetContext $context): string|Markup|CellTemplate
    {
        return $this->contentFor($context);
    }

    public function shortLabel(): string|Markup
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

    /**
     * Texts are aligned to the left, numbers to the right.
     */
    public function isText(): bool
    {
        return false;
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
