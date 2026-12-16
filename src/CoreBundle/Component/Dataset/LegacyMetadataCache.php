<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset;

use Symfony\Contracts\Service\ResetInterface;

/**
 * Process-local metadata cache shared with manually constructed legacy factories.
 */
final class LegacyMetadataCache implements ResetInterface
{
    private static ?self $shared = null;

    /**
     * @var array<string, array<int, array{order: string, rows: array<int, array<string, mixed>>}>>
     */
    private array $entries = [];

    public static function shared(): self
    {
        return self::$shared ??= new self();
    }

    /**
     * @return array<int, array<string, mixed>>|null Null denotes a cache miss, including a different requested order.
     */
    public function rows(string $table, int $accountId, ?string $order = null): ?array
    {
        $entry = $this->entries[$table][$accountId] ?? null;

        if ($entry === null || ($order !== null && $entry['order'] !== $order)) {
            return null;
        }

        return $entry['rows'];
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    public function store(string $table, int $accountId, string $order, array $rows): void
    {
        $this->entries[$table][$accountId] = [
            'order' => $order,
            'rows' => $rows,
        ];
    }

    public function clearAccount(string $table, int $accountId): void
    {
        unset($this->entries[$table][$accountId]);
    }

    public function clearTable(string $table): void
    {
        unset($this->entries[$table]);
    }

    public function reset(): void
    {
        $this->clear();
    }

    public function clear(): void
    {
        $this->entries = [];
    }
}
