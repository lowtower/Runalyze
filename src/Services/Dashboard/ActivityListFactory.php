<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Component\Account\AccountLocalDate;
use App\Component\Search\ActivityFilters;
use App\Component\Search\SearchFormFields;
use App\Component\Search\SearchFormOptions;
use App\Component\Search\SearchResultsFactory;
use App\Entity\Account;
use App\Services\Activity\SharedActivityUrlGenerator;
use App\Services\Configuration\ConfigurationManager;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class ActivityListFactory
{
    public function __construct(
        private SearchResultsFactory $searchResultsFactory,
        private SearchFormOptions $searchFormOptions,
        private SharedActivityUrlGenerator $sharedActivityUrls,
        private ConfigurationManager $configurationManager,
        private TranslatorInterface $translator,
        private ClockInterface $clock
    ) {}

    /**
     * @return array<string, mixed> data for templates/dashboard/activity_list.html.twig
     */
    public function create(Account $account, ActivityFilters $filters, int $page): array
    {
        $fields = new SearchFormFields(
            $this->configurationManager->getList($account),
            $this->searchFormOptions->forAccount($account->requireId()),
            $filters->values,
            $this->translator
        );
        $today = AccountLocalDate::fromInstant($account, $this->clock->now())->format('Y-m-d');

        return [
            'results' => $this->searchResultsFactory->create($account, $filters->forSearch($today), $page)
                ->templateData($this->sharedActivityUrls),
            'filters' => $filters->values,
            'filter_form' => $fields,
            'active_filters' => array_map(static fn (array $filter): array => [
                'label' => $filter['label'],
                'text' => $filter['text'],
                'remaining' => $filters->without($filter['names'])
                    ->values,
            ], $fields->activeFilters()),
        ];
    }
}
