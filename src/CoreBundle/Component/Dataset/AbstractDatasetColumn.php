<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset;

use Symfony\Contracts\Translation\TranslatorInterface;

abstract class AbstractDatasetColumn
{
    public function __construct(
        protected readonly TranslatorInterface $translator
    ) {}

    abstract public function label(): string;

    abstract public function stringFor(DatasetContext $context): string;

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
