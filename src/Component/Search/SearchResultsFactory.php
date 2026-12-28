<?php

declare(strict_types=1);

namespace App\Component\Search;

use App\Entity\Account;
use App\Services\Configuration\ConfigurationManager;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class SearchResultsFactory
{
    public function __construct(
        private Connection $connection,
        private ConfigurationManager $configurationManager,
        #[Autowire(param: 'app.database_prefix')]
        private string $databasePrefix,
        private TranslatorInterface $translator,
        private ClockInterface $clock
    ) {}

    /**
     * @param array<string, mixed> $filters
     */
    public function create(Account $account, array $filters, int $page = 0, bool $withResults = true, bool $withAllColumns = true): SearchResults
    {
        return new SearchResults(
            $this->connection,
            $this->configurationManager->getList($account),
            $account->requireId(),
            $this->databasePrefix,
            $filters,
            $this->translator,
            $this->clock->now()->getTimestamp(),
            $page,
            $withResults,
            $withAllColumns
        );
    }
}
